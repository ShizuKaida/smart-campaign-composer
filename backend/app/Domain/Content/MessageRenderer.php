<?php

namespace App\Domain\Content;

use App\Domain\Content\Offers\Offer;
use App\Enums\Channel;

/**
 * Turns a content into the message one recipient gets. Preview, the approval check and sending use this one path
 * (D-31). The email's HTML comes from the backend's template, never from Claude (D-32).
 */
final class MessageRenderer
{
    /**
     * Stored with each content, so a message can be traced to the template that produced it (D-41). Change the
     * version whenever the template's output changes.
     */
    private const TEMPLATE_VERSIONS = ['sms' => 'sms-v1', 'email' => 'email-v4'];

    public function __construct(private readonly Personalizer $personalizer) {}

    public function templateVersion(Channel $channel): string
    {
        return self::TEMPLATE_VERSIONS[$channel->value];
    }

    /**
     * @param  array<string, mixed>  $fields  fields that passed ContentValidator
     * @param  Offer|null  $offer  the campaign's offer, shown on the email's product cards (D-92)
     * @return array{text: string}|array{subject: string, preheader: string, html: string}
     */
    public function render(Channel $channel, array $fields, Recipient $recipient, ?Offer $offer = null): array
    {
        $fill = fn (string $text) => $this->personalizer->render($text, $recipient);

        if ($channel === Channel::Sms) {
            return ['text' => $fill($fields['text'])];
        }

        $subject = $fill($fields['subject']);
        $preheader = $fill($fields['preheader']);

        return [
            'subject' => $subject,
            'preheader' => $preheader,
            'html' => view('emails.campaign', [
                'subject' => $subject,
                'preheader' => $preheader,
                'headline' => $fill($fields['headline']),
                'paragraphs' => array_map($fill, $fields['paragraphs']),
                'buttonText' => $fill($fields['button_text']),
                'link' => $recipient->link,
                // The first products are shown; the rest are counted on a "+N" card (D-23).
                'products' => array_slice($recipient->products, 0, RecipientProducts::SHOWN),
                'moreProducts' => max(0, count($recipient->products) - RecipientProducts::SHOWN),
                'offer' => $offer ?? Offer::none(),
            ])->render(),
        ];
    }
}
