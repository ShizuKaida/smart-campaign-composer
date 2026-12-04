<?php

namespace App\Domain\Delivery;

use App\Enums\Channel;

/**
 * One message to hand to the provider. `key` identifies the message for the provider and is sent as its idempotency
 * key, so sending the same message again never sends it twice (D-18).
 */
final readonly class OutgoingMessage
{
    /**
     * @param  array<string, string>  $content  `text` for SMS; `subject`, `preheader` and `html` for email
     * @param  array<string, scalar|null>  $metadata  passed through to the provider, for example the campaign
     */
    private function __construct(
        public string $key,
        public Channel $channel,
        public string $to,
        public array $content,
        public array $metadata,
    ) {}

    /**
     * @param  array<string, scalar|null>  $metadata
     */
    public static function sms(string $key, string $phone, string $text, array $metadata = []): self
    {
        return new self($key, Channel::Sms, $phone, ['text' => $text], $metadata);
    }

    /**
     * @param  array<string, scalar|null>  $metadata
     */
    public static function email(string $key, string $address, string $subject, string $preheader, string $html, array $metadata = []): self
    {
        return new self($key, Channel::Email, $address, ['subject' => $subject, 'preheader' => $preheader, 'html' => $html], $metadata);
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return ['to' => $this->to] + $this->content + ['metadata' => (object) $this->metadata];
    }
}
