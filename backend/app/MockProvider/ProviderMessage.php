<?php

namespace App\MockProvider;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A message the mock provider accepted. It lives in the provider's own database (D-83).
 */
#[Fillable(['idempotency_key', 'channel', 'to', 'text', 'subject', 'preheader', 'html', 'metadata', 'campaign_id', 'accepted_at'])]
class ProviderMessage extends Model
{
    use HasUuids;

    protected $connection = 'provider';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'accepted_at' => 'datetime',
        ];
    }

    /**
     * What the provider answers about an accepted message.
     *
     * @return array{id: string, status: string, channel: string, to: string, accepted_at: string}
     */
    public function toReceipt(): array
    {
        return [
            'id' => $this->id,
            'status' => 'accepted',
            'channel' => $this->channel,
            'to' => $this->to,
            'accepted_at' => $this->accepted_at->toIso8601String(),
        ];
    }
}
