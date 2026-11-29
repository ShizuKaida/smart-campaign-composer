<?php

namespace App\Models;

use App\Enums\LlmPurpose;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'campaign_id', 'purpose', 'channel', 'driver', 'model', 'attempt', 'request', 'response', 'stop_reason', 'valid',
    'errors', 'input_tokens', 'output_tokens', 'latency_ms',
])]
class LlmCall extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => LlmPurpose::class,
            'request' => 'array',
            'response' => 'array',
            'valid' => 'boolean',
            'errors' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
