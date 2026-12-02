<?php

namespace App\Domain\Campaign;

use App\Domain\Content\AudienceRecipients;
use App\Domain\Content\ContentCheck;
use App\Domain\Content\ContentValidator;
use App\Domain\Content\Recipient;
use App\Domain\Scheduling\QuietHours;
use App\Domain\Scheduling\SendPlan;
use App\Domain\Scheduling\SendPlanner;
use App\Enums\CampaignStatus;
use App\Enums\Channel;
use App\Enums\DeliveryStatus;
use App\Enums\SendMode;
use App\Models\Campaign;
use App\Models\CampaignContent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Approving a campaign (D-07, D-18, D-41, D-84), in one transaction with the campaign row locked:
 * - the content is checked once more against every recipient; if anything is over a limit, nothing is approved;
 * - the recipient list and each person's products are fixed in `campaign_recipients`;
 * - one `deliveries` row per message is created with its send time;
 * - the campaign is locked.
 * Approving again returns the campaign as it is, without a second set of messages (D-18, layer 4).
 */
final class CampaignApproval
{
    private const CHUNK = 500;

    public function __construct(
        private readonly ContentValidator $validator,
        private readonly ContentCheck $check,
        private readonly AudienceRecipients $recipients,
        private readonly SendPlanner $planner,
    ) {}

    public function plan(SendMode $mode, ?CarbonImmutable $startsAt, QuietHours $quiet): SendPlan
    {
        return $this->planner->plan($mode, $startsAt, $quiet, CarbonImmutable::now());
    }

    /**
     * @throws CampaignBlocked
     */
    public function approve(Campaign $campaign, User $approver, SendMode $mode, ?CarbonImmutable $startsAt, QuietHours $quiet): Campaign
    {
        return DB::transaction(function () use ($campaign, $approver, $mode, $startsAt, $quiet) {
            $locked = Campaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();

            if ($locked->isLocked()) {
                return $locked;
            }

            if ($locked->status !== CampaignStatus::ContentReady) {
                throw new CampaignBlocked('campaign_not_ready', ['status' => $locked->status->value], 409);
            }

            $contents = $this->contents($locked);
            $this->finalCheck($locked, $contents);

            $plan = $this->plan($mode, $startsAt, $quiet);
            $wave = $locked->waves()->firstOrCreate(['position' => 1]);
            $created = 0;

            foreach ($locked->selectedChannels() as $channel) {
                $created += $this->createDeliveries($locked, $wave->id, $channel, $contents[$channel->value], $plan->sendAt);
            }

            if ($created === 0) {
                throw new CampaignBlocked('no_recipients');
            }

            $locked->update([
                'status' => CampaignStatus::Scheduled,
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'send_mode' => $mode,
                'starts_at' => $plan->requestedAt,
                'quiet_start' => $quiet->start,
                'quiet_end' => $quiet->end,
            ]);

            return $locked;
        });
    }

    /**
     * @return array<string, CampaignContent>
     */
    private function contents(Campaign $campaign): array
    {
        $contents = $campaign->contents()->get()->keyBy(fn (CampaignContent $content) => $content->channel->value)->all();

        foreach ($campaign->selectedChannels() as $channel) {
            if (! isset($contents[$channel->value])) {
                throw new CampaignBlocked('campaign_not_ready', ['missing_channel' => $channel->value], 409);
            }
        }

        return $contents;
    }

    /**
     * D-07: approval is blocked when any recipient's personalized text is over a limit.
     *
     * @param  array<string, CampaignContent>  $contents
     */
    private function finalCheck(Campaign $campaign, array $contents): void
    {
        $problems = [];

        foreach ($campaign->selectedChannels() as $channel) {
            $fields = $contents[$channel->value]->fields;
            // The same checks as saving, so content stored before a rule was added cannot be sent with it (D-80).
            $validation = $this->validator->validate($channel, $fields);
            $found = $validation->isValid() ? $this->check->run($campaign, $channel, $fields)->problems : $validation->errors;

            foreach ($found as $problem) {
                $problems[] = ['path' => "{$channel->value}.{$problem['path']}"] + $problem;
            }
        }

        if ($problems !== []) {
            throw new CampaignBlocked('approval_blocked', ['errors' => $problems]);
        }
    }

    private function createDeliveries(Campaign $campaign, int $waveId, Channel $channel, CampaignContent $content, CarbonImmutable $sendAt): int
    {
        $created = 0;
        $chunk = [];

        foreach ($this->recipients->each($campaign, $channel) as $recipient) {
            $chunk[] = $recipient;

            if (count($chunk) === self::CHUNK) {
                $created += $this->insertChunk($campaign, $waveId, $channel, $content, $sendAt, $chunk);
                $chunk = [];
            }
        }

        return $created + ($chunk === [] ? 0 : $this->insertChunk($campaign, $waveId, $channel, $content, $sendAt, $chunk));
    }

    /**
     * A customer in both channels' audiences is one recipient with two messages.
     *
     * @param  list<Recipient>  $recipients
     */
    private function insertChunk(Campaign $campaign, int $waveId, Channel $channel, CampaignContent $content, CarbonImmutable $sendAt, array $recipients): int
    {
        $now = now();

        DB::table('campaign_recipients')->insertOrIgnore(array_map(fn (Recipient $recipient) => [
            'campaign_id' => $campaign->id,
            'customer_id' => $recipient->customerId,
            'product_ids' => json_encode($recipient->productId === null ? [] : [$recipient->productId]),
            'created_at' => $now,
        ], $recipients));

        $recipientIds = DB::table('campaign_recipients')
            ->where('campaign_id', $campaign->id)
            ->whereIn('customer_id', array_map(fn (Recipient $recipient) => $recipient->customerId, $recipients))
            ->pluck('id', 'customer_id');

        DB::table('deliveries')->insert(array_map(fn (Recipient $recipient) => [
            'id' => (string) Str::uuid7(),
            'campaign_id' => $campaign->id,
            'campaign_wave_id' => $waveId,
            'campaign_recipient_id' => $recipientIds[$recipient->customerId],
            'customer_id' => $recipient->customerId,
            'channel' => $channel->value,
            'campaign_content_id' => $content->id,
            'status' => DeliveryStatus::Scheduled->value,
            'send_at' => $sendAt,
            'next_attempt_at' => $sendAt,
            'attempts' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ], $recipients));

        return count($recipients);
    }
}
