<?php

namespace App\Http\Requests;

use App\Enums\Channel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCampaignRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:120'],
            'brief' => ['required', 'string', 'min:10', 'max:2000'],
            // Channels are chosen before content is generated, so only the chosen ones get content (D-06).
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['required', 'distinct', Rule::enum(Channel::class)],
        ];
    }

    /**
     * @return list<Channel>
     */
    public function channels(): array
    {
        return array_map(fn (string $channel) => Channel::from($channel), $this->validated('channels'));
    }
}
