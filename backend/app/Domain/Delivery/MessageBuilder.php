<?php

namespace App\Domain\Delivery;

use App\Domain\Content\AudienceRecipients;
use App\Domain\Content\ContentCheck;
use App\Domain\Content\MessageRenderer;
use App\Domain\Content\Offers\Offer;
use App\Enums\Channel;
use App\Models\Delivery;

/**
 * Builds a message right before it is sent (D-31, D-41): the product fixed at approval and the customer's current name,
 * rendered by the same code as the preview. Consent is checked here, right before the provider call (rule 5), and the
 * text is checked against its limit again; a text over the limit is not shortened, it is not sent.
 */
final class MessageBuilder
{
    public function __construct(
        private readonly AudienceRecipients $recipients,
        private readonly MessageRenderer $renderer,
        private readonly ContentCheck $check,
    ) {}

    public function build(Delivery $delivery): PreparedMessage
    {
        $customer = $delivery->customer;
        $channel = $delivery->channel;

        if (! $customer->{$channel->consentColumn()}) {
            return PreparedMessage::skip('consent_withdrawn');
        }

        $recipient = $this->recipients->forDelivery($delivery);
        $fields = $delivery->content->fields;

        if (! $this->check->forRecipient($channel, $fields, $recipient)->passed()) {
            return PreparedMessage::fail('text_too_long');
        }

        $rendered = $this->renderer->render($channel, $fields, $recipient, Offer::of($delivery->campaign));
        // The names let the provider's inbox show the campaign and the recipient without reading the application's
        // database (D-44); the campaign name is null for an unnamed campaign. Only the address of this channel is sent.
        $metadata = [
            'campaign_id' => $delivery->campaign_id,
            'campaign_name' => $delivery->campaign->name,
            'delivery_id' => $delivery->id,
            'recipient_name' => trim("{$recipient->firstName} {$recipient->lastName}"),
        ];

        return PreparedMessage::ready($channel === Channel::Sms
            ? OutgoingMessage::sms($delivery->id, $customer->phone, $rendered['text'], $metadata)
            : OutgoingMessage::email($delivery->id, $customer->email, $rendered['subject'], $rendered['preheader'], $rendered['html'], $metadata));
    }
}
