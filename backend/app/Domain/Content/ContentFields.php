<?php

namespace App\Domain\Content;

use App\Domain\Segment\RuleErrors;
use App\Enums\Channel;

/**
 * The fields of each channel's content and the limits on them.
 */
final class ContentFields
{
    public const SMS_TEXT_LIMIT = 160;

    public const EMAIL_SUBJECT_LIMIT = 80;

    public const MAX_PARAGRAPHS = 3;

    /**
     * Limits on the personalized text, checked for every recipient (D-07, rule 5).
     *
     * @return array<string, int> field => characters
     */
    public function recipientLimits(Channel $channel): array
    {
        return match ($channel) {
            Channel::Sms => ['text' => self::SMS_TEXT_LIMIT],
            Channel::Email => ['subject' => self::EMAIL_SUBJECT_LIMIT],
        };
    }

    /**
     * Upper bounds on the template texts that keep the email layout readable.
     *
     * @return array<string, int> field => characters
     */
    public function templateLimits(Channel $channel): array
    {
        return match ($channel) {
            Channel::Sms => [],
            Channel::Email => ['preheader' => 120, 'headline' => 80, 'paragraphs' => 600, 'button_text' => 30],
        };
    }

    /**
     * Every text of a content as path => text, for example `paragraphs[1]`.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, string>
     */
    public function texts(array $fields): array
    {
        $texts = [];

        foreach ($fields as $name => $value) {
            if (is_array($value)) {
                foreach (array_values($value) as $index => $item) {
                    $texts[RuleErrors::path($name, $index)] = (string) $item;
                }
            } else {
                $texts[$name] = (string) $value;
            }
        }

        return $texts;
    }
}
