<?php

namespace App\Domain\Generation;

use App\Domain\Content\ContentFields;
use App\Domain\Content\ContentSchema;
use App\Domain\Content\Links\LinkTarget;
use App\Domain\Content\Variables;
use App\Enums\Channel;
use App\Enums\LinkType;
use App\Models\Campaign;

/**
 * The prompt and answer schema for writing one channel's content (D-30). Prompts are in English and ask for Turkish
 * output (D-55). The system prompt depends only on the channel, so it stays cacheable; the campaign, its audience and
 * its link go into the request.
 */
final class ContentPrompt
{
    public function __construct(
        private readonly ContentSchema $schema,
        private readonly Variables $variables,
    ) {}

    public function system(Channel $channel): string
    {
        $placeholders = implode(', ', array_map(fn (string $name) => '{{'.$name.'}}', $this->variables->forChannel($channel)));
        $kind = $channel === Channel::Sms ? 'SMS messages' : 'emails';

        return <<<PROMPT
        You write campaign {$kind} in Turkish for a Turkish e-commerce store, from a marketer's campaign brief.

        Rules:
        - Write natural, fluent Turkish. Use the tone the brief asks for; if it does not say, be warm and friendly and
          address the customer as "sen".
        - Personalize only with these placeholders, written exactly like this: {$placeholders}. Each always has a
          value. Use no other placeholders and no fill-in-the-blank brackets.
        - Never attach a suffix or an apostrophe to a placeholder, as in {{city}}'deki or {{first_name}}'in: a Turkish
          suffix changes with the word, so a fixed one is wrong for many customers. Build the sentence so that each
          placeholder stands alone, for example "{{city}} için" or "Merhaba {{first_name}},".
        - Never write URLs, domain names, HTML, Markdown or emojis.
        - Say only what the brief says: do not invent discounts, codes, prices, deadlines or products.
        - The texts go to every customer in the audience. The request gives the longest value of each placeholder in
          this audience; the limits must hold even for those. Count every character, including spaces and punctuation;
          Turkish letters count as one character each.

        {$this->channelRules($channel)}
        PROMPT;
    }

    /**
     * @param  array{recipients: int, longest: array<string, int>}  $audience  from ContentCheck::audience()
     */
    public function request(Campaign $campaign, Channel $channel, array $audience): string
    {
        $lines = ["<brief>\n{$campaign->brief}\n</brief>", ''];

        if ($campaign->name !== null) {
            $lines[] = "Campaign name: {$campaign->name}";
        }

        $assumptions = $campaign->segment_assumptions ?? [];

        if ($assumptions !== []) {
            $lines[] = 'How the audience was read from the brief (approved by the marketer):';
            array_push($lines, ...array_map(fn (string $assumption) => "- {$assumption}", $assumptions));
        }

        $lines[] = "Recipients: {$audience['recipients']} customers who accept {$channel->value}.";
        $lines[] = 'Longest placeholder values in this audience: '.implode(', ', array_map(
            fn (string $name) => '{{'.$name.'}} '.$audience['longest'][$name].' characters',
            $this->variables->forChannel($channel),
        )).'.';
        $lines[] = ($channel === Channel::Sms ? '{{link}} opens ' : 'The button opens ').$this->linkDescription(LinkTarget::of($campaign)).'.';
        $lines[] = '';
        $lines[] = $channel === Channel::Sms ? 'Write the SMS for this campaign.' : 'Write the email for this campaign.';

        return implode("\n", $lines);
    }

    /**
     * @param  list<array{path: string, code: string, params: array<string, mixed>}>  $errors
     */
    public function repair(array $errors): string
    {
        $list = json_encode($errors, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
        The answer did not pass validation. Fix every problem below and return the complete corrected JSON.
        "text_too_long" means that after the placeholders are filled, the text is longer than "limit" for "recipients"
        customers; the longest is "longest" characters, so shorten it by at least "shorten_by" characters.
        "suffix_after_placeholder" means a suffix is attached to that placeholder; rewrite the sentence so the
        placeholder stands alone.
        <errors>{$list}</errors>
        PROMPT;
    }

    /**
     * The channel's content schema without the keywords that only identify the file (D-39).
     *
     * @return array<string, mixed>
     */
    public function schema(Channel $channel): array
    {
        return array_diff_key($this->schema->definition($channel), array_flip(['$schema', '$id', 'title']));
    }

    private function channelRules(Channel $channel): string
    {
        if ($channel === Channel::Sms) {
            $limit = ContentFields::SMS_TEXT_LIMIT;

            return <<<RULES
            Return JSON with "text": one SMS of at most {$limit} characters after the placeholders are filled. Put
            {{link}} in it once, usually at the end.
            RULES;
        }

        $subject = ContentFields::EMAIL_SUBJECT_LIMIT;
        $paragraphs = ContentFields::MAX_PARAGRAPHS;

        return <<<RULES
        Return JSON with:
        - "subject": at most {$subject} characters after the placeholders are filled.
        - "preheader": one short sentence, at most 120 characters, shown next to the subject in the inbox. It adds to the
          subject instead of repeating it.
        - "headline": a short heading, at most 80 characters.
        - "paragraphs": one to {$paragraphs} short paragraphs, each at most 600 characters.
        - "button_text": a call to action of two or three words, at most 30 characters.
        The system builds the HTML and the button opens the campaign link, so the texts contain no link.
        RULES;
    }

    private function linkDescription(LinkTarget $target): string
    {
        return match ($target->type) {
            LinkType::Product => 'the page of the product this customer is interested in (from their cart or recently viewed products)',
            LinkType::Cart => "the customer's shopping cart",
            LinkType::Category => "the shop's \"{$target->category}\" category page",
            LinkType::Home => "the shop's home page",
            LinkType::Custom => 'a campaign page chosen by the marketer',
        };
    }
}
