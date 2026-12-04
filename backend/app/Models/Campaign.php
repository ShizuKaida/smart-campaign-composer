<?php

namespace App\Models;

use App\Enums\CampaignStatus;
use App\Enums\Channel;
use App\Enums\LinkType;
use App\Enums\OfferType;
use App\Enums\RuleSource;
use App\Enums\SendMode;
use Database\Factories\CampaignFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name', 'brief', 'brief_updated_at', 'channels', 'status', 'segment_rule', 'segment_rule_source', 'segment_assumptions',
    'segment_generated_by', 'link_type', 'link_category', 'link_url', 'offer_type', 'offer_percent', 'offer_buy',
    'offer_pay', 'send_mode', 'starts_at', 'quiet_start', 'quiet_end', 'created_by', 'approved_by', 'approved_at', 'cancelled_at', 'completed_at',
])]
class Campaign extends Model
{
    /** @use HasFactory<CampaignFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'brief_updated_at' => 'datetime',
            'channels' => 'array',
            'status' => CampaignStatus::class,
            'segment_rule' => 'array',
            'segment_rule_source' => RuleSource::class,
            'segment_assumptions' => 'array',
            'link_type' => LinkType::class,
            'offer_type' => OfferType::class,
            'offer_percent' => 'integer',
            'offer_buy' => 'integer',
            'offer_pay' => 'integer',
            'send_mode' => SendMode::class,
            'starts_at' => 'datetime',
            'approved_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * After approval the rule, content and link no longer change (D-84).
     */
    public function isLocked(): bool
    {
        return $this->status->isLocked();
    }

    /**
     * The channels selected for this campaign (D-06).
     *
     * @return list<Channel>
     */
    public function selectedChannels(): array
    {
        return array_map(fn (string $channel) => Channel::from($channel), $this->channels);
    }

    public function usesChannel(Channel $channel): bool
    {
        return in_array($channel->value, $this->channels, true);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<CampaignWave, $this>
     */
    public function waves(): HasMany
    {
        return $this->hasMany(CampaignWave::class);
    }

    /**
     * @return HasMany<CampaignContent, $this>
     */
    public function contents(): HasMany
    {
        return $this->hasMany(CampaignContent::class);
    }

    /**
     * @return HasMany<CampaignRecipient, $this>
     */
    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    /**
     * @return HasMany<Delivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    /**
     * @return HasMany<LlmCall, $this>
     */
    public function llmCalls(): HasMany
    {
        return $this->hasMany(LlmCall::class);
    }
}
