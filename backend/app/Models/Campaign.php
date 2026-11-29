<?php

namespace App\Models;

use App\Enums\CampaignStatus;
use App\Enums\RuleSource;
use Database\Factories\CampaignFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name', 'brief', 'channels', 'status', 'segment_rule', 'segment_rule_source', 'segment_assumptions',
    'segment_generated_by', 'created_by', 'approved_by', 'approved_at', 'cancelled_at',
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
            'channels' => 'array',
            'status' => CampaignStatus::class,
            'segment_rule' => 'array',
            'segment_rule_source' => RuleSource::class,
            'segment_assumptions' => 'array',
            'approved_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<LlmCall, $this>
     */
    public function llmCalls(): HasMany
    {
        return $this->hasMany(LlmCall::class);
    }
}
