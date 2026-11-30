<?php

namespace App\Domain\Delivery;

/**
 * An SMS and email provider behind an adapter (D-44). The mock provider and a real one differ only in the URL.
 */
interface MessageProvider
{
    /**
     * Hands one message to the provider. Never throws for provider or network problems; the result says what happened.
     */
    public function send(OutgoingMessage $message): SendResult;

    /**
     * Asks whether the provider already has the message with this key, to settle an uncertain attempt (D-83).
     */
    public function find(string $key): LookupResult;
}
