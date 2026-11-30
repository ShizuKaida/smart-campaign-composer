<?php

namespace App\Domain\Delivery;

/**
 * A message built right before sending: ready to hand to the provider, or not to be sent and why.
 */
final readonly class PreparedMessage
{
    private function __construct(
        public ?OutgoingMessage $message,
        public ?string $skipReason,
        public ?string $failReason,
    ) {}

    public static function ready(OutgoingMessage $message): self
    {
        return new self($message, null, null);
    }

    /** Not sent on purpose, for example because consent was withdrawn (rule 5). */
    public static function skip(string $reason): self
    {
        return new self(null, $reason, null);
    }

    /** Cannot be sent, for example because the text is now over its limit (D-41). */
    public static function fail(string $reason): self
    {
        return new self(null, null, $reason);
    }

    public function isReady(): bool
    {
        return $this->message !== null;
    }
}
