<?php

namespace App\Enums;

/**
 * Where one message is on its way to the provider (D-18, D-42, D-84).
 */
enum DeliveryStatus: string
{
    /** Waiting for its send time. */
    case Scheduled = 'scheduled';
    /** Handed to the channel's queue by the dispatcher. */
    case Queued = 'queued';
    /** Claimed by a worker; the provider call is running. */
    case Sending = 'sending';
    case Sent = 'sent';
    /** Waiting for its next attempt after a failure or a rate limit. */
    case RetryWait = 'retry_wait';
    case Failed = 'failed';
    /** Not sent on purpose, for example because the customer withdrew consent (rule 5). */
    case Skipped = 'skipped';
    case Cancelled = 'cancelled';

    public function isFinal(): bool
    {
        return in_array($this, [self::Sent, self::Failed, self::Skipped, self::Cancelled], true);
    }

    /**
     * @return list<string>
     */
    public static function finalValues(): array
    {
        return [self::Sent->value, self::Failed->value, self::Skipped->value, self::Cancelled->value];
    }
}
