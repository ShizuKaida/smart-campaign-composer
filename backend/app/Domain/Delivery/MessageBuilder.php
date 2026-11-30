<?php

namespace App\Domain\Delivery;

use App\Domain\Content\ContentCheck;
use App\Domain\Content\Links\LinkBuilder;
use App\Domain\Content\Links\LinkTarget;
use App\Domain\Content\MessageRenderer;
use App\Domain\Content\Recipient;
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
        private readonly LinkBuilder $links,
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

        $productId = $delivery->recipient->linkProductId();
        $recipient = new Recipient(
            $customer->id,
            $customer->first_name,
            $customer->last_name,
            $customer->city,
            $this->links->url(LinkTarget::of($delivery->campaign), $productId),
            $productId,
        );
        $fields = $delivery->content->fields;

        if (! $this->check->forRecipient($channel, $fields, $recipient)->passed()) {
            return PreparedMessage::fail('text_too_long');
        }

        $rendered = $this->renderer->render($channel, $fields, $recipient);
        $metadata = ['campaign_id' => $delivery->campaign_id, 'delivery_id' => $delivery->id];

        return PreparedMessage::ready($channel === Channel::Sms
            ? OutgoingMessage::sms($delivery->id, $customer->phone, $rendered['text'], $metadata)
            : OutgoingMessage::email($delivery->id, $customer->email, $rendered['subject'], $rendered['preheader'], $rendered['html'], $metadata));
    }
}
