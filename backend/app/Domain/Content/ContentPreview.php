<?php

namespace App\Domain\Content;

use App\Domain\Content\Offers\Offer;
use App\Enums\Channel;
use App\Models\Campaign;

/**
 * What the marketer sees while editing (D-07, D-31): the message for a sample recipient, by default the one with the
 * longest name, and the result of the check against every recipient. It works on unsaved fields.
 */
final class ContentPreview
{
    public function __construct(
        private readonly ContentValidator $validator,
        private readonly ContentCheck $check,
        private readonly AudienceRecipients $recipients,
        private readonly MessageRenderer $renderer,
    ) {}

    /**
     * @param  string|object|array<string, mixed>  $fields
     * @return array{errors: list<array{path: string, code: string, params: array<string, mixed>}>}|array{recipients: int, problems: list<array{path: string, code: string, params: array<string, mixed>}>, sample: array<string, mixed>|null, message: array<string, string>|null}
     */
    public function preview(Campaign $campaign, Channel $channel, string|object|array $fields, ?Recipient $sample = null): array
    {
        $validation = $this->validator->validate($channel, $fields);

        if (! $validation->isValid()) {
            return ['errors' => $validation->errors];
        }

        $check = $this->check->run($campaign, $channel, $validation->fields);
        $sample ??= $check->sample;

        return $check->toArray() + [
            'sample' => $sample?->toArray(),
            'message' => $sample === null ? null : $this->renderer->render($channel, $validation->fields, $sample, Offer::of($campaign)),
        ];
    }

    public function recipient(Campaign $campaign, Channel $channel, int $customerId): ?Recipient
    {
        return $this->recipients->find($campaign, $channel, $customerId);
    }
}
