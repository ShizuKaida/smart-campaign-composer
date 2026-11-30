<?php

namespace App\Domain\Delivery;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Talks to the provider's HTTP API (D-44, D-83) and turns each answer into a SendOutcome:
 *
 * | Answer                                | Outcome      |
 * |---------------------------------------|--------------|
 * | 2xx                                   | Sent         |
 * | 429                                   | RateLimited  |
 * | 503, 408, no connection               | NotSent      |
 * | other 5xx, timeout while waiting      | Uncertain    |
 * | other 4xx                             | Rejected     |
 *
 * A 500 is not treated as "not sent": the provider may have taken the message before failing (D-83).
 */
final class HttpMessageProvider implements MessageProvider
{
    private const DEFAULT_RETRY_AFTER_SECONDS = 1;

    public function send(OutgoingMessage $message): SendResult
    {
        try {
            $response = $this->client()
                ->withHeaders(['Idempotency-Key' => $message->key])
                ->post("/v1/{$message->channel->value}", $message->payload());
        } catch (ConnectionException $e) {
            return $this->connectionFailure($e);
        }

        return $this->classify($response);
    }

    public function find(string $key): LookupResult
    {
        try {
            $response = $this->client()->get('/v1/messages/'.rawurlencode($key));
        } catch (ConnectionException) {
            return LookupResult::unknown('connection_failed');
        }

        return match (true) {
            $response->successful() => LookupResult::found((string) $response->json('id')),
            $response->status() === 404 => LookupResult::notFound(),
            default => LookupResult::unknown("http_{$response->status()}"),
        };
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(config('delivery.provider.url'))
            ->acceptJson()
            ->asJson()
            ->timeout(config('delivery.provider.timeout'))
            ->connectTimeout(config('delivery.provider.connect_timeout'));
    }

    private function classify(Response $response): SendResult
    {
        $status = $response->status();
        $reason = (string) ($response->json('error.code') ?? "http_{$status}");

        return match (true) {
            $response->successful() => SendResult::sent((string) $response->json('id')),
            $status === 429 => SendResult::rateLimited($this->retryAfter($response) ?? self::DEFAULT_RETRY_AFTER_SECONDS, $reason),
            $status === 503, $status === 408 => SendResult::notSent($reason, $this->retryAfter($response), $status),
            $status >= 500 => SendResult::uncertain($reason, $status),
            default => SendResult::rejected($reason, $status),
        };
    }

    /**
     * cURL errors 6 (host not found) and 7 (could not connect) mean nothing was sent. Anything else, such as a timeout
     * while waiting for the answer, may have reached the provider.
     */
    private function connectionFailure(ConnectionException $e): SendResult
    {
        return preg_match('/cURL error (6|7):/', $e->getMessage()) === 1
            ? SendResult::notSent('connection_failed')
            : SendResult::uncertain('timeout');
    }

    private function retryAfter(Response $response): ?int
    {
        $header = $response->header('Retry-After');

        return is_numeric($header) ? max(0, (int) $header) : null;
    }
}
