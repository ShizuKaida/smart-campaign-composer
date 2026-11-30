<?php

namespace App\Enums;

/**
 * Campaign lifecycle (D-74, D-80, D-84). After approval the campaign is locked: its rule, content and link no longer
 * change.
 */
enum CampaignStatus: string
{
    case Draft = 'draft';
    case AudienceReady = 'audience_ready';
    /** Every selected channel has valid content. */
    case ContentReady = 'content_ready';
    /** Approved; recipients and messages are fixed and waiting for their send time. */
    case Scheduled = 'scheduled';
    case Sending = 'sending';
    /** Every message reached a final state. */
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function isLocked(): bool
    {
        return in_array($this, [self::Scheduled, self::Sending, self::Completed, self::Cancelled], true);
    }

    /**
     * Messages that ran out of attempts can be tried again while the campaign is approved and not cancelled (D-85).
     */
    public function allowsRetry(): bool
    {
        return in_array($this, [self::Scheduled, self::Sending, self::Completed], true);
    }
}
