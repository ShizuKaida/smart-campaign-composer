<?php

namespace App\Enums;

/**
 * Campaign lifecycle. Later stages (content, approval, sending) are added by the modules that introduce them.
 */
enum CampaignStatus: string
{
    case Draft = 'draft';
    case AudienceReady = 'audience_ready';
}
