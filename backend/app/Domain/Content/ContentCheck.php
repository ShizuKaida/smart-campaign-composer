<?php

namespace App\Domain\Content;

use App\Enums\Channel;
use App\Models\Campaign;

/**
 * Checks a content against every recipient of its channel (D-07): the SMS text and the email subject are personalized
 * for each one and measured. A text that is too long is reported, never shortened (rule 5).
 */
final class ContentCheck
{
    public function __construct(
        private readonly AudienceRecipients $recipients,
        private readonly Personalizer $personalizer,
        private readonly ContentFields $fields,
    ) {}

    /**
     * @param  array<string, mixed>  $fields  fields that passed ContentValidator
     */
    public function run(Campaign $campaign, Channel $channel, array $fields): ContentCheckResult
    {
        return $this->measure($channel, $fields, $this->recipients->each($campaign, $channel));
    }

    /**
     * The same check for one recipient, right before their message is sent: a name that changed after approval could
     * push the text over the limit (D-41).
     *
     * @param  array<string, mixed>  $fields
     */
    public function forRecipient(Channel $channel, array $fields, Recipient $recipient): ContentCheckResult
    {
        return $this->measure($channel, $fields, [$recipient]);
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  iterable<Recipient>  $recipients
     */
    private function measure(Channel $channel, array $fields, iterable $recipients): ContentCheckResult
    {
        $limits = $this->fields->recipientLimits($channel);
        $over = array_fill_keys(array_keys($limits), 0);
        $longest = array_fill_keys(array_keys($limits), 0);
        $count = 0;
        $sample = null;

        foreach ($recipients as $recipient) {
            $count++;

            if ($sample === null || $recipient->nameLength() > $sample->nameLength()) {
                $sample = $recipient;
            }

            foreach ($limits as $field => $limit) {
                $length = $this->personalizer->length($fields[$field], $recipient);
                $longest[$field] = max($longest[$field], $length);

                if ($length > $limit) {
                    $over[$field]++;
                }
            }
        }

        $problems = [];

        foreach ($limits as $field => $limit) {
            if ($over[$field] > 0) {
                $problems[] = ['path' => $field, 'code' => 'text_too_long', 'params' => [
                    'limit' => $limit,
                    'recipients' => $over[$field],
                    'longest' => $longest[$field],
                    'shorten_by' => $longest[$field] - $limit,
                ]];
            }
        }

        $measured = [];

        foreach ($limits as $field => $limit) {
            $measured[$field] = ['limit' => $limit, 'longest' => $longest[$field]];
        }

        return new ContentCheckResult($count, $problems, $sample, $measured);
    }

    /**
     * The longest value of each placeholder in the channel's audience, so Claude can write within the limits.
     *
     * @return array{recipients: int, longest: array<string, int>}
     */
    public function audience(Campaign $campaign, Channel $channel): array
    {
        $longest = [Variables::FIRST_NAME => 0, Variables::LAST_NAME => 0, Variables::CITY => 0, Variables::LINK => 0];
        $count = 0;

        foreach ($this->recipients->each($campaign, $channel) as $recipient) {
            $count++;

            foreach ($longest as $variable => $length) {
                $longest[$variable] = max($length, mb_strlen($recipient->value($variable)));
            }
        }

        return ['recipients' => $count, 'longest' => $longest];
    }
}
