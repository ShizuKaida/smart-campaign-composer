<?php

namespace App\Domain\Delivery;

/**
 * One attempt to deliver a message (D-18, D-83). After an uncertain attempt the provider is asked first whether it
 * already has the message: if it does, the message counts as sent and is not sent again. If it does not, or cannot
 * say, the message is sent again with the same key, which the provider answers with its first result when it does
 * have it. Counting attempts and waiting between them is the scheduler's job (D-42).
 */
final class DeliveryAttempt
{
    public function __construct(private readonly MessageProvider $provider) {}

    public function run(OutgoingMessage $message, bool $previousWasUncertain = false): SendResult
    {
        if ($previousWasUncertain) {
            $lookup = $this->lookup($message->key);

            if ($lookup->found === true) {
                return SendResult::sent((string) $lookup->providerMessageId, 'found_after_uncertain');
            }
        }

        return $this->provider->send($message);
    }

    /**
     * Only asks whether the provider has the message; nothing is sent. Used to settle an uncertain attempt before
     * deciding whether a new send may start at all (D-84).
     */
    public function lookup(string $key): LookupResult
    {
        return $this->provider->find($key);
    }
}
