<?php

namespace App\Domain\Monitoring;

use App\Domain\Delivery\DeliveryCounts;
use App\Enums\Channel;
use App\Enums\DeliveryStatus;
use App\Models\Campaign;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What the dashboard shows, polled every second (D-14, D-85): the sending speed and message counts per channel, the
 * state of the workers and the scheduler, and the latest approved campaigns with their counts.
 */
final class DashboardStats
{
    public function __construct(
        private readonly DeliveryCounts $counts,
        private readonly SystemStatus $status,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $now = CarbonImmutable::now();

        return [
            'generated_at' => $now->toIso8601String(),
            'rate_per_second' => (int) config('delivery.rate_per_second'),
            'throughput_window_seconds' => (int) config('monitoring.throughput_window_seconds'),
            'channels' => $this->channels($now),
            'system' => $this->status->report(),
            'campaigns' => $this->campaigns(),
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function channels(CarbonImmutable $now): array
    {
        $window = (int) config('monitoring.throughput_window_seconds');
        $statuses = array_fill_keys(array_map(fn (DeliveryStatus $status) => $status->value, DeliveryStatus::cases()), 0);
        $channels = [];

        foreach (Channel::cases() as $channel) {
            $channels[$channel->value] = ['per_second' => 0.0, 'statuses' => $statuses];
        }

        foreach (DB::table('deliveries')->selectRaw('channel, status, count(*) as count')->groupBy('channel', 'status')->get() as $row) {
            $channels[$row->channel]['statuses'][$row->status] = (int) $row->count;
        }

        $sent = DB::table('deliveries')
            ->where('sent_at', '>=', $now->subSeconds($window))
            ->selectRaw('channel, count(*) as count')
            ->groupBy('channel')
            ->pluck('count', 'channel');

        foreach ($sent as $channel => $count) {
            $channels[$channel]['per_second'] = round($count / $window, 1);
        }

        return $channels;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function campaigns(): array
    {
        $campaigns = Campaign::query()
            ->whereNotNull('approved_at')
            ->orderByDesc('approved_at')
            ->limit((int) config('monitoring.dashboard_campaigns'))
            ->get();

        $ids = $campaigns->pluck('id')->all();
        $counts = $this->counts->byStatus($campaigns);
        $reasons = $this->counts->notSentReasons($ids);
        $retryable = $this->counts->retryable($ids);
        $sendAt = DB::table('deliveries')->whereIn('campaign_id', $ids)->selectRaw('campaign_id, min(send_at) as send_at')->groupBy('campaign_id')->pluck('send_at', 'campaign_id');

        return $campaigns->map(fn (Campaign $campaign) => [
            'id' => $campaign->id,
            'name' => $campaign->name,
            'brief' => $campaign->brief,
            'channels' => $campaign->channels,
            'status' => $campaign->status->value,
            'approved_at' => $campaign->approved_at?->toIso8601String(),
            'send_at' => isset($sendAt[$campaign->id]) ? CarbonImmutable::parse($sendAt[$campaign->id])->toIso8601String() : null,
            'completed_at' => $campaign->completed_at?->toIso8601String(),
            'cancelled_at' => $campaign->cancelled_at?->toIso8601String(),
            'deliveries' => $counts[$campaign->id],
            'not_sent_reasons' => (object) $reasons[$campaign->id],
            'retryable' => $retryable[$campaign->id],
        ])->values()->all();
    }
}
