<?php

namespace App\Domain\Delivery;

/**
 * What one attempt to hand a message to the provider means for the message (D-18, D-83).
 */
enum SendOutcome: string
{
    /** The provider accepted it. */
    case Sent = 'sent';

    /** The provider refused it for good, for example an invalid number. Retrying does not help. */
    case Rejected = 'rejected';

    /** The provider asked to wait; it did not take the message. */
    case RateLimited = 'rate_limited';

    /** It certainly did not reach the provider: no connection, or the provider said it is unavailable. */
    case NotSent = 'not_sent';

    /** A 500, 502, 504 or a timeout: the provider may or may not have taken it. The next attempt asks it first. */
    case Uncertain = 'uncertain';
}
