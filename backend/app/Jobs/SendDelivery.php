<?php

namespace App\Jobs;

use App\Domain\Delivery\DeliverySender;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends one message, on its channel's queue (D-12). Attempts and waits are counted in the database, not by the queue
 * (D-18, D-42): the job only goes back to the queue when the channel's send slot is more than a second away.
 */
class SendDelivery implements ShouldQueue
{
    use Queueable;

    public int $timeout = 30;

    /** An unexpected error is retried a few times, 5 s apart; after that the dispatcher's recovery takes over. */
    public int $maxExceptions = 3;

    public int $backoff = 5;

    public function __construct(public readonly string $deliveryId) {}

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHour();
    }

    public function handle(DeliverySender $sender): void
    {
        $wait = $sender->send($this->deliveryId);

        if ($wait !== null) {
            $this->release((int) ceil($wait));
        }
    }
}
