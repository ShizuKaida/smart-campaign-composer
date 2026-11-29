<?php

namespace App\Domain\Content;

use App\Enums\Channel;

/**
 * The placeholders content may use, written as `{{first_name}}` (D-32). Every one always has a value: names and city
 * are required customer fields, and {{link}} falls back to the shop's home page (D-79).
 */
final class Variables
{
    public const FIRST_NAME = 'first_name';

    public const LAST_NAME = 'last_name';

    public const CITY = 'city';

    public const LINK = 'link';

    /**
     * Anything between double braces is treated as a placeholder, so a misspelled one is reported instead of being sent.
     */
    public const PATTERN = '/\{\{\s*(.*?)\s*\}\}/u';

    /**
     * @return list<string>
     */
    public function forChannel(Channel $channel): array
    {
        return match ($channel) {
            Channel::Sms => [self::FIRST_NAME, self::LAST_NAME, self::CITY, self::LINK],
            // The email's button opens the link, so its texts do not contain it.
            Channel::Email => [self::FIRST_NAME, self::LAST_NAME, self::CITY],
        };
    }

    /**
     * The placeholder names a text uses, in order, including unknown ones.
     *
     * @return list<string>
     */
    public static function used(string $text): array
    {
        preg_match_all(self::PATTERN, $text, $matches);

        return $matches[1];
    }
}
