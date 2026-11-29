<?php

namespace App\Enums;

/**
 * What an LLM call is for.
 */
enum LlmPurpose: string
{
    case Segment = 'segment';
    case ContentSms = 'content_sms';
    case ContentEmail = 'content_email';
}
