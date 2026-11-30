<?php

namespace App\Domain\Delivery;

/**
 * Whether the provider has a message with a given key: found, not found, or it could not say.
 */
final readonly class LookupResult
{
    private function __construct(
        public ?bool $found,
        public ?string $providerMessageId = null,
        public ?string $reason = null,
    ) {}

    public static function found(string $providerMessageId): self
    {
        return new self(true, $providerMessageId);
    }

    public static function notFound(): self
    {
        return new self(false);
    }

    public static function unknown(string $reason): self
    {
        return new self(null, reason: $reason);
    }
}
