<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\DeliveryStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message of a campaign (D-18, D-41). Its ID is the provider's idempotency key.
 */
#[Fillable([
    'campaign_id', 'campaign_wave_id', 'campaign_recipient_id', 'customer_id', 'channel', 'campaign_content_id',
    'status', 'send_at', 'next_attempt_at', 'attempts', 'last_outcome', 'last_reason', 'provider_message_id',
    'queued_at', 'claimed_at', 'sent_at', 'failed_at',
])]
class Delivery extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => Channel::class,
            'status' => DeliveryStatus::class,
            'send_at' => 'datetime',
            'next_attempt_at' => 'datetime',
            'queued_at' => 'datetime',
            'claimed_at' => 'datetime',
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<CampaignRecipient, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(CampaignRecipient::class, 'campaign_recipient_id');
    }

    /**
     * @return BelongsTo<CampaignContent, $this>
     */
    public function content(): BelongsTo
    {
        return $this->belongsTo(CampaignContent::class, 'campaign_content_id');
    }
}
