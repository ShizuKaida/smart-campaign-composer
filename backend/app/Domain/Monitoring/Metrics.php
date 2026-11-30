<?php

namespace App\Domain\Monitoring;

use App\Domain\Delivery\SendOutcome;
use App\Enums\Channel;
use Closure;
use Prometheus\CollectorRegistry;
use Throwable;

/**
 * Counts what happens while sending, in Redis so every worker adds to the same numbers (D-46). Prometheus reads them
 * through `/metrics`. Recording a metric never breaks sending: a failure, connecting to Redis included, is reported and
 * the message goes on.
 */
final class Metrics
{
    public const NAMESPACE = 'scc';

    /** Seconds; the mock provider answers in 30–200 ms and times out after 5 s (D-83). */
    private const DURATION_BUCKETS = [0.05, 0.1, 0.2, 0.5, 1, 2, 5, 10];

    private ?CollectorRegistry $registry = null;

    /**
     * @param  Closure(): CollectorRegistry  $connect  makes the Redis-backed registry; called on first use, and again
     *                                                 after a failed attempt
     */
    public function __construct(private readonly Closure $connect) {}

    public function registry(): CollectorRegistry
    {
        return $this->registry ??= ($this->connect)();
    }

    public function providerRequest(Channel $channel, SendOutcome $outcome, float $seconds): void
    {
        $this->record(function () use ($channel, $outcome, $seconds) {
            $this->registry()->getOrRegisterCounter(self::NAMESPACE, 'provider_requests_total', 'Send requests to the message provider, by outcome.', ['channel', 'outcome'])
                ->inc([$channel->value, $outcome->value]);
            $this->registry()->getOrRegisterHistogram(self::NAMESPACE, 'provider_request_duration_seconds', 'Time the message provider took to answer a send request.', ['channel'], self::DURATION_BUCKETS)
                ->observe($seconds, [$channel->value]);
        });
    }

    /**
     * @param  'found'|'not_found'|'unknown'  $result
     */
    public function providerLookup(Channel $channel, string $result): void
    {
        $this->record(fn () => $this->registry()->getOrRegisterCounter(self::NAMESPACE, 'provider_lookups_total', 'Questions to the provider about an uncertain message, by answer.', ['channel', 'result'])
            ->inc([$channel->value, $result]));
    }

    public function sendSlotWait(Channel $channel, float $seconds): void
    {
        $this->record(fn () => $this->registry()->getOrRegisterCounter(self::NAMESPACE, 'send_slot_wait_seconds_total', 'Time workers waited for a send slot of the rate limit.', ['channel'])
            ->incBy($seconds, [$channel->value]));
    }

    public function queued(Channel $channel, int $count): void
    {
        if ($count === 0) {
            return;
        }

        $this->record(fn () => $this->registry()->getOrRegisterCounter(self::NAMESPACE, 'deliveries_queued_total', 'Messages the dispatcher handed to a channel queue.', ['channel'])
            ->incBy($count, [$channel->value]));
    }

    private function record(callable $write): void
    {
        try {
            $write();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
