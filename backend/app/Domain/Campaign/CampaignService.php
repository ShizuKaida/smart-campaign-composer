<?php

namespace App\Domain\Campaign;

use App\Domain\Content\ContentCheck;
use App\Domain\Content\ContentValidator;
use App\Domain\Content\Links\LinkTarget;
use App\Domain\Content\MessageRenderer;
use App\Domain\Content\Offers\Offer;
use App\Domain\Delivery\DeliveryCounts;
use App\Domain\Delivery\SendOutcome;
use App\Domain\Generation\ContentGeneration;
use App\Domain\Generation\ContentGenerator;
use App\Domain\Generation\GenerationEvent;
use App\Domain\Generation\SegmentGeneration;
use App\Domain\Generation\SegmentGenerator;
use App\Domain\Llm\LlmUnavailable;
use App\Domain\Scheduling\QuietHours;
use App\Domain\Segment\SegmentRuleValidator;
use App\Domain\Segment\ValidationResult;
use App\Enums\CampaignStatus;
use App\Enums\Channel;
use App\Enums\ContentSource;
use App\Enums\DeliveryStatus;
use App\Enums\RuleSource;
use App\Models\Campaign;
use App\Models\CampaignContent;
use App\Models\CampaignWave;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Generator;
use Illuminate\Support\Facades\DB;

/**
 * Campaign lifecycle operations (D-50). Controllers only translate HTTP to these calls (rule 3).
 */
final class CampaignService
{
    public function __construct(
        private readonly SegmentGenerator $segmentGenerator,
        private readonly SegmentRuleValidator $ruleValidator,
        private readonly ContentGenerator $contentGenerator,
        private readonly ContentValidator $contentValidator,
        private readonly ContentCheck $contentCheck,
        private readonly MessageRenderer $renderer,
    ) {}

    /**
     * @param  list<Channel>  $channels  the channels chosen before any content is generated (D-06)
     */
    public function create(User $creator, string $brief, array $channels, ?string $name = null): Campaign
    {
        return Campaign::query()->create([
            'name' => $name,
            'brief' => $brief,
            'channels' => array_values(array_unique(array_map(fn (Channel $channel) => $channel->value, $channels))),
            'status' => CampaignStatus::Draft,
            'created_by' => $creator->id,
        ]);
    }

    /**
     * Asks the LLM for a rule and stores it when it is valid, together with the link target Claude proposed (D-79).
     * A changed brief is stored only together with the rule read from it, so the two always describe each other (D-87).
     *
     * @throws LlmUnavailable
     */
    public function generateSegment(Campaign $campaign, ?string $brief = null): SegmentGeneration
    {
        $brief = $brief === $campaign->brief ? null : $brief;
        $generation = $this->segmentGenerator->generate($campaign, $brief);

        if ($generation->isSuccessful()) {
            $this->whileEditable($campaign, function () use ($campaign, $generation, $brief) {
                $campaign->update([
                    'segment_rule' => $generation->rule,
                    'segment_rule_source' => RuleSource::Llm,
                    'segment_assumptions' => $generation->assumptions,
                    'segment_generated_by' => $generation->driver,
                    'link_type' => $generation->link->type,
                    'link_category' => $generation->link->category,
                    'link_url' => null,
                ] + $generation->offer->toColumns() + ($brief === null ? [] : ['brief' => $brief, 'brief_updated_at' => now()]));
                $this->refreshStatus($campaign);
            });
        }

        return $generation;
    }

    /**
     * Stores a rule the marketer edited, after the same validation a generated rule gets (D-05, D-29). Claude's
     * assumptions described the rule it wrote, so they are cleared and no longer reach the content prompt (D-87).
     *
     * @param  string|object|array<string, mixed>  $rule
     */
    public function updateSegment(Campaign $campaign, string|object|array $rule): ValidationResult
    {
        $result = $this->ruleValidator->validate($rule);

        if ($result->isValid()) {
            $this->whileEditable($campaign, function () use ($campaign, $result) {
                $campaign->update([
                    'segment_rule' => $result->rule(),
                    'segment_rule_source' => RuleSource::Manual,
                    'segment_assumptions' => null,
                ]);
                $this->refreshStatus($campaign);
            });
        }

        return $result;
    }

    /**
     * Changes the page {{link}} opens. Texts keep their {{link}} placeholder, so they need no rewriting; the limits
     * are checked again with the new links whenever the content is checked (D-79).
     */
    public function updateLink(Campaign $campaign, LinkTarget $target): void
    {
        $this->whileEditable($campaign, fn () => $campaign->update([
            'link_type' => $target->type,
            'link_category' => $target->category,
            'link_url' => $target->url,
        ]));
    }

    /**
     * Changes the offer the email's product cards show (D-92). The texts are not rewritten; they say the offer in
     * their own words.
     */
    public function updateOffer(Campaign $campaign, Offer $offer): void
    {
        $this->whileEditable($campaign, fn () => $campaign->update($offer->toColumns()));
    }

    /**
     * Writes a channel's content with the LLM and stores it when it is valid. Yields the stream's events (D-13).
     *
     * @return Generator<int, GenerationEvent, mixed, ContentGeneration>
     *
     * @throws LlmUnavailable
     */
    public function generateContent(Campaign $campaign, Channel $channel): Generator
    {
        $generation = yield from $this->contentGenerator->generate($campaign, $channel);

        if ($generation->isSuccessful()) {
            $this->storeContent($campaign, $channel, $generation->fields, ContentSource::Llm, $generation->driver);
        }

        return $generation;
    }

    /**
     * Stores content the marketer edited, after the same validation and recipient check generated content gets.
     *
     * @param  string|object|array<string, mixed>  $fields
     * @return list<array{path: string, code: string, params: array<string, mixed>}> the problems; empty when stored
     */
    public function updateContent(Campaign $campaign, Channel $channel, string|object|array $fields): array
    {
        $validation = $this->contentValidator->validate($channel, $fields);

        if (! $validation->isValid()) {
            return $validation->errors;
        }

        $check = $this->contentCheck->run($campaign, $channel, $validation->fields);

        if (! $check->passed()) {
            return $check->problems;
        }

        $this->storeContent($campaign, $channel, $validation->fields, ContentSource::Manual, null);

        return [];
    }

    /**
     * Stops a scheduled or sending campaign (D-84): messages not yet handed to the provider are cancelled; one being
     * sent right now finishes and is recorded, but is not sent again. Cancelling again changes nothing.
     *
     * @throws CampaignBlocked
     */
    public function cancel(Campaign $campaign): Campaign
    {
        return DB::transaction(function () use ($campaign) {
            $locked = Campaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === CampaignStatus::Cancelled || $locked->status === CampaignStatus::Completed) {
                return $locked;
            }

            if ($locked->status !== CampaignStatus::Scheduled && $locked->status !== CampaignStatus::Sending) {
                throw new CampaignBlocked('campaign_not_cancellable', ['status' => $locked->status->value], 409);
            }

            $pending = fn () => $locked->deliveries()
                ->whereIn('status', [DeliveryStatus::Scheduled, DeliveryStatus::Queued, DeliveryStatus::RetryWait]);
            $uncertain = SendOutcome::Uncertain->value;

            $pending()
                ->where(fn ($query) => $query->whereNull('last_outcome')->orWhere('last_outcome', '!=', $uncertain))
                ->update(['status' => DeliveryStatus::Cancelled]);

            // The provider may already have these. They are not sent again; the worker asks the provider now and
            // closes them as sent or cancelled (D-84).
            $pending()
                ->where('last_outcome', $uncertain)
                ->where('status', '!=', DeliveryStatus::Queued)
                ->update(['next_attempt_at' => now()]);

            $locked->update(['status' => CampaignStatus::Cancelled, 'cancelled_at' => now()]);

            return $locked;
        });
    }

    /**
     * Tries again the messages that ran out of attempts (D-18, D-85). They get a new round of attempts, starting outside
     * the campaign's quiet hours; one whose last attempt was uncertain is asked about first, so it is never sent twice.
     * A completed campaign goes back to sending.
     *
     * @return int how many messages were put back
     *
     * @throws CampaignBlocked
     */
    public function retryFailed(Campaign $campaign): int
    {
        return DB::transaction(function () use ($campaign) {
            $locked = Campaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->allowsRetry()) {
                throw new CampaignBlocked('campaign_not_retryable', ['status' => $locked->status->value], 409);
            }

            $retried = DeliveryCounts::retryableQuery(DB::table('deliveries'))
                ->where('campaign_id', $locked->id)
                ->update([
                    'status' => DeliveryStatus::RetryWait->value,
                    'attempts' => 0,
                    'next_attempt_at' => QuietHours::forCampaign($locked)->firstMomentOutside(CarbonImmutable::now()),
                    'failed_at' => null,
                    'updated_at' => now(),
                ]);

            if ($retried > 0 && $locked->status === CampaignStatus::Completed) {
                $locked->update(['status' => CampaignStatus::Sending, 'completed_at' => null]);
            }

            return $retried;
        });
    }

    public function content(Campaign $campaign, Channel $channel): ?CampaignContent
    {
        return $campaign->contents()->where('channel', $channel->value)->first();
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function storeContent(Campaign $campaign, Channel $channel, array $fields, ContentSource $source, ?string $driver): void
    {
        $this->whileEditable($campaign, function () use ($campaign, $channel, $fields, $source, $driver) {
            CampaignContent::query()->updateOrCreate(
                ['campaign_wave_id' => $this->firstWave($campaign)->id, 'channel' => $channel->value],
                [
                    'campaign_id' => $campaign->id,
                    'fields' => $fields,
                    'source' => $source,
                    'generated_by' => $driver,
                    'template_version' => $this->renderer->templateVersion($channel),
                ],
            );

            $this->refreshStatus($campaign);
        });
    }

    /**
     * Changes the rule, content or link only while the campaign is not approved (D-84). The campaign row is locked, so
     * an approval cannot happen in between, and a change that arrives after approval, such as a generation that was
     * still running, is refused instead of unlocking the campaign.
     *
     * @throws CampaignBlocked
     */
    private function whileEditable(Campaign $campaign, Closure $change): void
    {
        DB::transaction(function () use ($campaign, $change) {
            $current = Campaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();

            if ($current->isLocked()) {
                throw new CampaignBlocked('campaign_locked', ['status' => $current->status->value], 409);
            }

            $change();
        });
    }

    /**
     * The MVP sends a campaign once, so it has a single wave (D-08, D-63).
     */
    private function firstWave(Campaign $campaign): CampaignWave
    {
        return $campaign->waves()->firstOrCreate(['position' => 1]);
    }

    /**
     * The status follows from what the campaign has: no rule yet, a rule, or content for every selected channel.
     */
    private function refreshStatus(Campaign $campaign): void
    {
        $withContent = $campaign->contents()->toBase()->pluck('channel')->all();

        $status = match (true) {
            $campaign->segment_rule === null => CampaignStatus::Draft,
            array_diff($campaign->channels, $withContent) === [] => CampaignStatus::ContentReady,
            default => CampaignStatus::AudienceReady,
        };

        $campaign->update(['status' => $status]);
    }
}
