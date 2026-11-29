<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\ContentSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The content template of one send for one channel. `fields` hold text with {{placeholders}}: `{text}` for SMS,
 * `{subject, preheader, headline, paragraphs, button_text}` for email.
 */
#[Fillable(['campaign_id', 'campaign_wave_id', 'channel', 'fields', 'source', 'generated_by', 'template_version'])]
class CampaignContent extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => Channel::class,
            'fields' => 'array',
            'source' => ContentSource::class,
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
     * @return BelongsTo<CampaignWave, $this>
     */
    public function wave(): BelongsTo
    {
        return $this->belongsTo(CampaignWave::class, 'campaign_wave_id');
    }
}
