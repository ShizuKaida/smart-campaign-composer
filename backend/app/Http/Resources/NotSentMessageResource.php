<?php

namespace App\Http\Resources;

use App\Enums\Channel;
use App\Models\Delivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A message that did not reach its recipient (D-90). The reason is a code the UI turns into text (D-56).
 *
 * @mixin Delivery
 */
class NotSentMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'channel' => $this->channel->value,
            'status' => $this->status->value,
            'reason' => $this->last_reason ?? 'unknown',
            'attempts' => $this->attempts,
            'at' => ($this->failed_at ?? $this->updated_at)?->toIso8601String(),
            'recipient' => [
                'first_name' => $this->customer->first_name,
                'last_name' => $this->customer->last_name,
                // The address this message was meant for.
                'address' => $this->channel === Channel::Sms ? $this->customer->phone : $this->customer->email,
            ],
        ];
    }
}
