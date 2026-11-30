<?php

namespace App\Domain\Delivery;

use App\Domain\Monitoring\Heartbeat;
use App\Domain\Monitoring\Metrics;
use App\Enums\CampaignStatus;
use App\Enums\Channel;
use App\Enums\DeliveryStatus;
use App\Jobs\SendDelivery;
use Illuminate\Support\Facades\DB;

/**
 * Runs every second (D-15, D-42, D-43, D-84):
 * - recovers messages a worker lost: claimed too long ago (uncertain, asked about on the next attempt) or queued too
 *   long ago (queued again);
 * - queues each channel's due messages, picked with FOR UPDATE SKIP LOCKED so two dispatchers never take the same row;
 *   the channel's queue never holds more than one second of its sending rate;
 * - moves campaigns to `sending` and, when nothing is left, to `completed`;
 * - records that it ran, so health checks can tell whether the scheduler is running (D-85).
 */
final class Dispatcher
{
    public function __construct(
        private readonly Heartbeat $heartbeat,
        private readonly Metrics $metrics,
    ) {}

    /**
     * @return array<string, int> messages queued per channel
     */
    public function tick(): array
    {
        $this->recoverStuck();

        $queued = [];

        foreach (Channel::cases() as $channel) {
            $queued[$channel->value] = $this->queueDue($channel, (int) config('delivery.rate_per_second'));
            $this->metrics->queued($channel, $queued[$channel->value]);
        }

        $this->updateCampaigns();
        $this->heartbeat->beat(Heartbeat::DISPATCHER);

        return $queued;
    }

    private function queueDue(Channel $channel, int $rate): int
    {
        // At most one second of work waits in the queue. When the provider is slower than the rate, the rest waits here
        // in the database, in order, instead of piling up in Redis until it looks lost.
        $limit = $rate - DB::table('deliveries')
            ->where('status', DeliveryStatus::Queued->value)
            ->where('channel', $channel->value)
            ->count();

        if ($limit <= 0) {
            return 0;
        }

        $ids = DB::transaction(function () use ($channel, $limit) {
            $ids = DB::table('deliveries')
                ->where('channel', $channel->value)
                ->whereIn('status', [DeliveryStatus::Scheduled->value, DeliveryStatus::RetryWait->value])
                ->where('next_attempt_at', '<=', now())
                ->orderBy('next_attempt_at')
                ->limit($limit)
                ->lock('for update skip locked')
                ->pluck('id')
                ->all();

            if ($ids !== []) {
                DB::table('deliveries')->whereIn('id', $ids)->update([
                    'status' => DeliveryStatus::Queued->value,
                    'queued_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $ids;
        });

        // Jobs are queued after the commit, so a worker never sees a message that is not queued yet.
        foreach ($ids as $id) {
            SendDelivery::dispatch($id)->onQueue($channel->value);
        }

        return count($ids);
    }

    private function recoverStuck(): void
    {
        $now = now();

        // The provider may have the message (D-83): the next attempt asks first. Without attempts left, it fails.
        $stuckSending = fn () => DB::table('deliveries')
            ->where('status', DeliveryStatus::Sending->value)
            ->where('claimed_at', '<', $now->copy()->subSeconds(config('delivery.stuck_sending_seconds')));
        $lost = ['last_outcome' => SendOutcome::Uncertain->value, 'last_reason' => 'worker_lost', 'updated_at' => $now];

        $stuckSending()->where('attempts', '>=', config('delivery.max_attempts'))
            ->update(['status' => DeliveryStatus::Failed->value, 'failed_at' => $now] + $lost);
        $stuckSending()->update(['status' => DeliveryStatus::RetryWait->value, 'next_attempt_at' => $now] + $lost);

        // The job was lost before a worker took it; queueing again is safe because claiming is atomic.
        DB::table('deliveries')
            ->where('status', DeliveryStatus::Queued->value)
            ->where('queued_at', '<', $now->copy()->subSeconds(config('delivery.stuck_queued_seconds')))
            ->update([
                'status' => DeliveryStatus::Scheduled->value,
                'next_attempt_at' => $now,
                'updated_at' => $now,
            ]);
    }

    private function updateCampaigns(): void
    {
        DB::table('campaigns')
            ->where('status', CampaignStatus::Scheduled->value)
            ->whereExists(fn ($query) => $query->from('deliveries')
                ->whereColumn('deliveries.campaign_id', 'campaigns.id')
                ->where('deliveries.status', '!=', DeliveryStatus::Scheduled->value))
            ->update(['status' => CampaignStatus::Sending->value, 'updated_at' => now()]);

        DB::table('campaigns')
            ->where('status', CampaignStatus::Sending->value)
            ->whereNotExists(fn ($query) => $query->from('deliveries')
                ->whereColumn('deliveries.campaign_id', 'campaigns.id')
                ->whereNotIn('deliveries.status', DeliveryStatus::finalValues()))
            ->update(['status' => CampaignStatus::Completed->value, 'completed_at' => now(), 'updated_at' => now()]);
    }
}
