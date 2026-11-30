<?php

namespace App\Domain\Delivery;

/**
 * The outcome of one attempt, with what the next step needs: the provider's message ID, how long to wait, and a reason
 * code for the delivery record.
 */
final readonly class SendResult
{
    private function __construct(
        public SendOutcome $outcome,
        public ?string $providerMessageId = null,
        public ?int $retryAfterSeconds = null,
        public ?string $reason = null,
        public ?int $httpStatus = null,
    ) {}

    public static function sent(string $providerMessageId, ?string $reason = null): self
    {
        return new self(SendOutcome::Sent, $providerMessageId, reason: $reason);
    }

    public static function rejected(string $reason, ?int $httpStatus = null): self
    {
        return new self(SendOutcome::Rejected, reason: $reason, httpStatus: $httpStatus);
    }

    public static function rateLimited(int $retryAfterSeconds, string $reason = 'rate_limited'): self
    {
        return new self(SendOutcome::RateLimited, retryAfterSeconds: $retryAfterSeconds, reason: $reason, httpStatus: 429);
    }

    public static function notSent(string $reason, ?int $retryAfterSeconds = null, ?int $httpStatus = null): self
    {
        return new self(SendOutcome::NotSent, retryAfterSeconds: $retryAfterSeconds, reason: $reason, httpStatus: $httpStatus);
    }

    public static function uncertain(string $reason, ?int $httpStatus = null): self
    {
        return new self(SendOutcome::Uncertain, reason: $reason, httpStatus: $httpStatus);
    }
}
