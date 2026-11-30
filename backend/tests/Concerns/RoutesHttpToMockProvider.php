<?php

namespace Tests\Concerns;

use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Sends the application's provider requests to the mock provider's routes inside the test, so the adapter and the
 * provider are tested against each other without a network (D-83). A simulated timeout comes back as the timeout the
 * HTTP client would raise; `providerDown` and `lookupsFail` stand for network problems the provider cannot simulate.
 */
trait RoutesHttpToMockProvider
{
    protected bool $providerDown = false;

    protected bool $lookupsFail = false;

    /** Runs while the provider handles a request, for example to cancel a campaign during its provider call. */
    protected ?Closure $whileProviderHandles = null;

    protected function routeHttpToMockProvider(): void
    {
        Http::fake(function (Request $request) {
            if ($this->providerDown) {
                return Http::failedConnection('cURL error 7: Failed to connect to nginx port 8081: Connection refused');
            }

            if ($this->whileProviderHandles !== null) {
                ($this->whileProviderHandles)($request);
            }

            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if ($this->lookupsFail && str_starts_with($path, '/v1/messages/')) {
                return Http::failedConnection('cURL error 28: Operation timed out after 5000 milliseconds');
            }

            $headers = array_map(fn (array $values) => $values[0], $request->headers());
            $response = $this->call($request->method(), $path, [], [], [], $this->transformHeadersToServerVars($headers), $request->body());

            if (str_starts_with((string) $response->headers->get('X-Mock-Outcome'), 'timeout')) {
                return Http::failedConnection('cURL error 28: Operation timed out after 5000 milliseconds');
            }

            return Http::response($response->getContent(), $response->getStatusCode(), $response->headers->all());
        });
    }
}
