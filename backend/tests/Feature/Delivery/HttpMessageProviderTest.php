<?php

namespace Tests\Feature\Delivery;

use App\Domain\Delivery\HttpMessageProvider;
use App\Domain\Delivery\OutgoingMessage;
use App\Domain\Delivery\SendOutcome;
use App\Domain\Delivery\SendResult;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * How the adapter reads each kind of answer (D-83). The provider's own behavior is tested in MockProviderApiTest and,
 * together with this adapter, in ProviderScenariosTest.
 */
class HttpMessageProviderTest extends TestCase
{
    public function test_it_sends_the_message_with_its_key_and_reads_the_provider_id(): void
    {
        Http::fake(['*' => Http::response(['id' => 'p-1', 'status' => 'accepted'], 202)]);

        $result = $this->send(OutgoingMessage::sms('d-1', '+905551234567', 'Merhaba', ['campaign_id' => 'c-1']));

        $this->assertSame([SendOutcome::Sent, 'p-1'], [$result->outcome, $result->providerMessageId]);
        Http::assertSent(fn (Request $request) => $request->url() === 'http://mock-provider.test/v1/sms'
            && $request->header('Idempotency-Key') === ['d-1']
            && json_decode($request->body(), true) === ['to' => '+905551234567', 'text' => 'Merhaba', 'metadata' => ['campaign_id' => 'c-1']]);
    }

    public function test_an_email_goes_to_the_email_endpoint(): void
    {
        Http::fake(['*' => Http::response(['id' => 'p-2'], 202)]);

        $this->send(OutgoingMessage::email('d-2', 'ayse@example.com', 'Konu', 'Ön metin', '<p>x</p>'));

        Http::assertSent(fn (Request $request) => $request->url() === 'http://mock-provider.test/v1/email'
            && $request['subject'] === 'Konu' && $request['html'] === '<p>x</p>');
    }

    public function test_each_answer_becomes_an_outcome(): void
    {
        $cases = [
            [Http::response(['error' => ['code' => 'rate_limited']], 429, ['Retry-After' => '3']), SendOutcome::RateLimited, 'rate_limited', 3],
            [Http::response([], 429), SendOutcome::RateLimited, 'http_429', 1],
            [Http::response(['error' => ['code' => 'unavailable']], 503, ['Retry-After' => '2']), SendOutcome::NotSent, 'unavailable', 2],
            [Http::response([], 408), SendOutcome::NotSent, 'http_408', null],
            [Http::response(['error' => ['code' => 'internal_error']], 500), SendOutcome::Uncertain, 'internal_error', null],
            [Http::response('Bad Gateway', 502), SendOutcome::Uncertain, 'http_502', null],
            [Http::response([], 504), SendOutcome::Uncertain, 'http_504', null],
            [Http::response(['error' => ['code' => 'invalid_recipient']], 422), SendOutcome::Rejected, 'invalid_recipient', null],
            [Http::response([], 400), SendOutcome::Rejected, 'http_400', null],
        ];

        foreach ($cases as [$response, $outcome, $reason, $retryAfter]) {
            $this->answer($response);

            $result = $this->send(OutgoingMessage::sms('d-1', '+905551234567', 'Merhaba'));

            $this->assertSame([$outcome, $reason, $retryAfter], [$result->outcome, $result->reason, $result->retryAfterSeconds], $reason);
        }
    }

    public function test_no_connection_means_not_sent_but_a_timeout_is_uncertain(): void
    {
        $this->answer(Http::failedConnection('cURL error 7: Failed to connect to nginx port 8081'));
        $refused = $this->send(OutgoingMessage::sms('d-1', '+905551234567', 'Merhaba'));

        $this->answer(Http::failedConnection('cURL error 28: Operation timed out after 5001 milliseconds'));
        $timedOut = $this->send(OutgoingMessage::sms('d-1', '+905551234567', 'Merhaba'));

        $this->assertSame([SendOutcome::NotSent, 'connection_failed'], [$refused->outcome, $refused->reason]);
        $this->assertSame([SendOutcome::Uncertain, 'timeout'], [$timedOut->outcome, $timedOut->reason]);
    }

    public function test_a_lookup_says_found_not_found_or_unknown(): void
    {
        $provider = $this->app->make(HttpMessageProvider::class);

        $this->answer(Http::response(['id' => 'p-1'], 200));
        $this->assertSame([true, 'p-1'], [$provider->find('d-1')->found, $provider->find('d-1')->providerMessageId]);

        $this->answer(Http::response(['error' => ['code' => 'not_found']], 404));
        $this->assertFalse($provider->find('d-1')->found);

        $this->answer(Http::response([], 500));
        $this->assertNull($provider->find('d-1')->found);

        $this->answer(Http::failedConnection('cURL error 28: Operation timed out'));
        $this->assertNull($provider->find('d-1')->found);
    }

    /**
     * A fresh fake for each answer: a second Http::fake() in the same test would add a stub after the first one, and
     * the first would keep answering.
     */
    private function answer(mixed $response): void
    {
        Http::swap(new Factory);
        Http::fake(['*' => $response]);
    }

    private function send(OutgoingMessage $message): SendResult
    {
        return $this->app->make(HttpMessageProvider::class)->send($message);
    }
}
