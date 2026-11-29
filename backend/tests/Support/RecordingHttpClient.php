<?php

namespace Tests\Support;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * A PSR-18 client for tests: records every request and answers with queued responses or throws queued exceptions.
 * It replaces the HTTP layer under the Anthropic SDK, so no request ever leaves the machine.
 */
final class RecordingHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<ResponseInterface|Throwable> */
    private array $queue = [];

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    public function respond(int $status, array $body, array $headers = []): self
    {
        $this->queue[] = new Response($status, ['content-type' => 'application/json'] + $headers, json_encode($body));

        return $this;
    }

    public function fail(Throwable $exception): self
    {
        $this->queue[] = $exception;

        return $this;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue) ?? throw new \LogicException('No response queued for '.$request->getUri());

        if ($next instanceof Throwable) {
            throw $next;
        }

        return $next;
    }

    /**
     * @return array<string, mixed>
     */
    public function lastBody(): array
    {
        $request = end($this->requests);
        $request->getBody()->rewind();

        return json_decode((string) $request->getBody(), true);
    }
}
