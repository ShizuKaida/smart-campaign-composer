<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One send of a campaign (D-08). The MVP has exactly one.
 */
#[Fillable(['campaign_id', 'position'])]
class CampaignWave extends Model
{
    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * @return HasMany<CampaignContent, $this>
     */
    public function contents(): HasMany
    {
        return $this->hasMany(CampaignContent::class);
    }
}
