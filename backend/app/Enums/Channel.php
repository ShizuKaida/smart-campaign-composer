<?php

namespace App\Enums;

enum Channel: string
{
    case Sms = 'sms';
    case Email = 'email';

    /**
     * The customer column that says whether they accept this channel (rule 5).
     */
    public function consentColumn(): string
    {
        return match ($this) {
            self::Sms => 'sms_opt_in',
            self::Email => 'email_opt_in',
        };
    }
}
