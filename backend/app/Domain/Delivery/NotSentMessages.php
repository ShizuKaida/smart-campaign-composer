<?php

namespace App\Domain\Delivery;

use App\Enums\Channel;
use App\Enums\DeliveryStatus;
use App\Models\Campaign;
use App\Models\Delivery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * The messages of a campaign that did not reach their recipient: failed after their attempts or skipped, such as a
 * withdrawn consent (D-85). With the recipient, so the marketer sees who did not get the campaign and why (D-90).
 */
final class NotSentMessages
{
    public const PER_PAGE = 20;

    /**
     * The latest first.
     *
     * @return LengthAwarePaginator<int, Delivery>
     */
    public function page(Campaign $campaign, ?Channel $channel, int $page): LengthAwarePaginator
    {
        return Delivery::query()
            ->with('customer:id,first_name,last_name,email,phone')
            ->where('campaign_id', $campaign->id)
            ->whereIn('status', [DeliveryStatus::Failed, DeliveryStatus::Skipped])
            ->when($channel !== null, fn ($query) => $query->where('channel', $channel->value))
            ->orderByDesc('updated_at')
            ->orderBy('id')
            ->paginate(self::PER_PAGE, ['id', 'customer_id', 'channel', 'status', 'last_reason', 'attempts', 'failed_at', 'updated_at'], 'page', $page);
    }
}
