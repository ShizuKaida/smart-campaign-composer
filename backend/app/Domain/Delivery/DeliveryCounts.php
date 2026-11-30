<?php

namespace App\Domain\Delivery;

use App\Enums\CampaignStatus;
use App\Enums\DeliveryStatus;
use App\Models\Campaign;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Message counts of campaigns, for the sending card and the dashboard (D-14, D-85), with one grouped query for any
 * number of campaigns.
 */
final class DeliveryCounts
{
    /**
     * By status, per channel and in total.
     *
     * @param  iterable<Campaign>  $campaigns
     * @return array<string, array{total: int, statuses: array<string, int>, channels: array<string, array<string, int>>}>
     */
    public function byStatus(iterable $campaigns): array
    {
        $statuses = array_fill_keys(array_map(fn (DeliveryStatus $status) => $status->value, DeliveryStatus::cases()), 0);
        $counts = [];

        foreach ($campaigns as $campaign) {
            $counts[$campaign->id] = ['total' => 0, 'statuses' => $statuses, 'channels' => []];

            foreach ($campaign->selectedChannels() as $channel) {
                $counts[$campaign->id]['channels'][$channel->value] = $statuses;
            }
        }

        $rows = DB::table('deliveries')
            ->whereIn('campaign_id', array_keys($counts))
            ->selectRaw('campaign_id, channel, status, count(*) as count')
            ->groupBy('campaign_id', 'channel', 'status')
            ->get();

        foreach ($rows as $row) {
            $count = (int) $row->count;
            $counts[$row->campaign_id]['total'] += $count;
            $counts[$row->campaign_id]['statuses'][$row->status] += $count;
            $counts[$row->campaign_id]['channels'][$row->channel][$row->status] = $count;
        }

        return $counts;
    }

    /**
     * Why messages were not sent: failed and skipped ones by reason, e.g. ['invalid_recipient' => 3].
     *
     * @param  list<string>  $campaignIds
     * @return array<string, array<string, int>>
     */
    public function notSentReasons(array $campaignIds): array
    {
        $reasons = array_fill_keys($campaignIds, []);

        $rows = DB::table('deliveries')
            ->whereIn('campaign_id', $campaignIds)
            ->whereIn('status', [DeliveryStatus::Failed->value, DeliveryStatus::Skipped->value])
            ->selectRaw("campaign_id, coalesce(last_reason, 'unknown') as reason, count(*) as count")
            ->groupBy('campaign_id', 'reason')
            ->get();

        foreach ($rows as $row) {
            $reasons[$row->campaign_id][$row->reason] = (int) $row->count;
        }

        return $reasons;
    }

    /**
     * Failed messages that can be tried again (D-18): those that ran out of attempts because the provider did not
     * take them or could not say. A rejected recipient, a text over its limit or a withdrawn consent stays as it is.
     *
     * @param  list<string>  $campaignIds
     * @return array<string, int>
     */
    public function retryable(array $campaignIds): array
    {
        $allowing = array_values(array_map(
            fn (CampaignStatus $status) => $status->value,
            array_filter(CampaignStatus::cases(), fn (CampaignStatus $status) => $status->allowsRetry()),
        ));

        $rows = self::retryableQuery(DB::table('deliveries'))
            ->whereIn('campaign_id', $campaignIds)
            // A cancelled campaign cannot be tried again, so it offers nothing to try.
            ->whereIn('campaign_id', DB::table('campaigns')->select('id')->whereIn('status', $allowing))
            ->selectRaw('campaign_id, count(*) as count')
            ->groupBy('campaign_id')
            ->pluck('count', 'campaign_id');

        return array_map(fn (string $id) => (int) ($rows[$id] ?? 0), array_combine($campaignIds, $campaignIds));
    }

    public static function retryableQuery(Builder $query): Builder
    {
        return $query
            ->where('status', DeliveryStatus::Failed->value)
            ->whereIn('last_outcome', [SendOutcome::NotSent->value, SendOutcome::Uncertain->value])
            // A text that grew over its limit keeps the outcome of an earlier attempt; trying again cannot help it.
            ->where(fn (Builder $reason) => $reason->whereNull('last_reason')->orWhere('last_reason', '!=', 'text_too_long'));
    }
}
