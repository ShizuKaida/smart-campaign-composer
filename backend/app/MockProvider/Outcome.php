<?php

namespace App\MockProvider;

/**
 * What the mock provider does with one request (D-83). "After store" outcomes take the message but lose the answer,
 * which is what makes a 500 or a timeout uncertain for the client.
 */
enum Outcome: string
{
    case Accepted = 'accepted';
    case InvalidRecipient = 'invalid_recipient';
    case RateLimited = 'rate_limited';
    case Unavailable = 'unavailable';
    case ServerErrorBeforeStore = 'server_error_before_store';
    case ServerErrorAfterStore = 'server_error_after_store';
    case TimeoutBeforeStore = 'timeout_before_store';
    case TimeoutAfterStore = 'timeout_after_store';

    public function storesMessage(): bool
    {
        return in_array($this, [self::Accepted, self::ServerErrorAfterStore, self::TimeoutAfterStore], true);
    }

    public function isTimeout(): bool
    {
        return $this === self::TimeoutBeforeStore || $this === self::TimeoutAfterStore;
    }
}
