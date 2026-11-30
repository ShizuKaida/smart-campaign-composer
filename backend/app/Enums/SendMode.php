<?php

namespace App\Enums;

/**
 * When an approved campaign starts (D-21). Sending by usage hours comes with P5.
 */
enum SendMode: string
{
    case Immediate = 'immediate';
    case Scheduled = 'scheduled';
}
