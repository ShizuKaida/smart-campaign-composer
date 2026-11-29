<?php

namespace App\Domain\Campaign;

use App\Domain\Content\ContentCheck;
use App\Domain\Content\ContentValidator;
use App\Domain\Content\Links\LinkTarget;
use App\Domain\Content\MessageRenderer;
use App\Domain\Generation\ContentGeneration;
use App\Domain\Generation\ContentGenerator;
use App\Domain\Generation\GenerationEvent;
use App\Domain\Generation\SegmentGeneration;
use App\Domain\Generation\SegmentGenerator;
use App\Domain\Llm\LlmUnavailable;
use App\Domain\Segment\SegmentRuleValidator;
use App\Domain\Segment\ValidationResult;
use App\Enums\CampaignStatus;
use App\Enums\Channel;
use App\Enums\ContentSource;
use App\Enums\RuleSource;
use App\Models\Campaign;
use App\Models\CampaignContent;
use App\Models\CampaignWave;
use App\Models\User;
use Generator;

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
     *
     * @throws LlmUnavailable
     */
    public function generateSegment(Campaign $campaign): SegmentGeneration
    {
        $generation = $this->segmentGenerator->generate($campaign);

        if ($generation->isSuccessful()) {
            $campaign->update([
                'segment_rule' => $generation->rule,
                'segment_rule_source' => RuleSource::Llm,
                'segment_assumptions' => $generation->assumptions,
                'segment_generated_by' => $generation->driver,
                'link_type' => $generation->link->type,
                'link_category' => $generation->link->category,
                'link_url' => null,
            ]);
            $this->refreshStatus($campaign);
        }

        return $generation;
    }

    /**
     * Stores a rule the marketer edited, after the same validation a generated rule gets (D-05, D-29).
     *
     * @param  string|object|array<string, mixed>  $rule
     */
    public function updateSegment(Campaign $campaign, string|object|array $rule): ValidationResult
    {
        $result = $this->ruleValidator->validate($rule);

        if ($result->isValid()) {
            $campaign->update([
                'segment_rule' => $result->rule(),
                'segment_rule_source' => RuleSource::Manual,
            ]);
            $this->refreshStatus($campaign);
        }

        return $result;
    }

    /**
     * Changes the page {{link}} opens. Texts keep their {{link}} placeholder, so they need no rewriting; the limits
     * are checked again with the new links whenever the content is checked (D-79).
     */
    public function updateLink(Campaign $campaign, LinkTarget $target): void
    {
        $campaign->update([
            'link_type' => $target->type,
            'link_category' => $target->category,
            'link_url' => $target->url,
        ]);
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

    public function content(Campaign $campaign, Channel $channel): ?CampaignContent
    {
        return $campaign->contents()->where('channel', $channel->value)->first();
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function storeContent(Campaign $campaign, Channel $channel, array $fields, ContentSource $source, ?string $driver): void
    {
        $wave = $this->firstWave($campaign);

        CampaignContent::query()->updateOrCreate(
            ['campaign_wave_id' => $wave->id, 'channel' => $channel->value],
            [
                'campaign_id' => $campaign->id,
                'fields' => $fields,
                'source' => $source,
                'generated_by' => $driver,
                'template_version' => $this->renderer->templateVersion($channel),
            ],
        );

        $this->refreshStatus($campaign);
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
