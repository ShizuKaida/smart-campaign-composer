<?php

namespace Tests\Feature\Delivery;

use App\Domain\Delivery\DeliveryAttempt;
use App\Domain\Delivery\OutgoingMessage;
use App\Domain\Delivery\SendOutcome;
use App\Domain\Delivery\SendResult;
use App\MockProvider\Outcome;
use App\MockProvider\ProviderMessage;
use App\MockProvider\Scenarios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\RoutesHttpToMockProvider;
use Tests\TestCase;

/**
 * The adapter against the mock provider, attempt by attempt (D-18, D-83). Each scenario checks the outcome of every
 * attempt and that the provider ends up with the message at most once. Waiting and counting attempts is the
 * scheduler's job (M8); here the attempts follow each other directly.
 */
class ProviderScenariosTest extends TestCase
{
    use RefreshDatabase, RoutesHttpToMockProvider;

    protected array $connectionsToTransact = [null, 'provider'];

    private const PHONE = '+905551234567';

    private OutgoingMessage $message;

    protected function setUp(): void
    {
        parent::setUp();

        $this->routeHttpToMockProvider();
        $this->message = OutgoingMessage::sms('delivery-1', self::PHONE, 'Merhaba Ayşe', ['campaign_id' => 'c-1']);
    }

    public function test_rate_limited_first_then_sent(): void
    {
        $this->scenario(Outcome::RateLimited);

        $first = $this->attempt();
        $second = $this->attempt();

        $this->assertSame([SendOutcome::RateLimited, 1], [$first->outcome, $first->retryAfterSeconds]);
        $this->assertSame(SendOutcome::Sent, $second->outcome);
        $this->assertStoredOnce($second);
    }

    public function test_unavailable_first_then_sent(): void
    {
        $this->scenario(Outcome::Unavailable);

        $this->assertSame(SendOutcome::NotSent, $this->attempt()->outcome);
        $this->assertStoredOnce($this->attempt());
    }

    public function test_a_500_before_storing_is_uncertain_and_the_lookup_allows_sending_again(): void
    {
        $this->scenario(Outcome::ServerErrorBeforeStore);

        $first = $this->attempt();
        $second = $this->attempt(previousWasUncertain: true);

        $this->assertSame([SendOutcome::Uncertain, 500], [$first->outcome, $first->httpStatus]);
        $this->assertSame([SendOutcome::Sent, null], [$second->outcome, $second->reason]);
        $this->assertStoredOnce($second);
    }

    public function test_a_500_after_storing_is_found_by_the_lookup_and_not_sent_again(): void
    {
        $this->scenario(Outcome::ServerErrorAfterStore);

        $first = $this->attempt();
        $second = $this->attempt(previousWasUncertain: true);

        $this->assertSame(SendOutcome::Uncertain, $first->outcome);
        $this->assertSame([SendOutcome::Sent, 'found_after_uncertain'], [$second->outcome, $second->reason]);
        $this->assertStoredOnce($second);
        $this->assertSame(1, $this->sendRequests(), 'the message was handed over only once');
    }

    public function test_a_timeout_after_storing_is_found_by_the_lookup(): void
    {
        $this->scenario(Outcome::TimeoutAfterStore);

        $first = $this->attempt();
        $second = $this->attempt(previousWasUncertain: true);

        $this->assertSame([SendOutcome::Uncertain, 'timeout'], [$first->outcome, $first->reason]);
        $this->assertSame([SendOutcome::Sent, 'found_after_uncertain'], [$second->outcome, $second->reason]);
        $this->assertStoredOnce($second);
    }

    public function test_a_timeout_before_storing_is_not_found_and_sent_again(): void
    {
        $this->scenario(Outcome::TimeoutBeforeStore);

        $this->assertSame(SendOutcome::Uncertain, $this->attempt()->outcome);
        $second = $this->attempt(previousWasUncertain: true);

        $this->assertSame([SendOutcome::Sent, null], [$second->outcome, $second->reason]);
        $this->assertStoredOnce($second);
    }

    public function test_when_the_lookup_fails_the_same_key_brings_back_the_first_answer(): void
    {
        $this->scenario(Outcome::ServerErrorAfterStore);
        $this->assertSame(SendOutcome::Uncertain, $this->attempt()->outcome);

        $this->lookupsFail = true;
        $second = $this->attempt(previousWasUncertain: true);

        $this->assertSame(SendOutcome::Sent, $second->outcome);
        $this->assertStoredOnce($second);
        $this->assertSame(2, $this->sendRequests(), 'sent again with the same key, and the provider replayed its answer');
    }

    public function test_an_invalid_number_is_rejected_for_good(): void
    {
        $this->scenario(Outcome::InvalidRecipient);

        $result = $this->attempt();

        $this->assertSame([SendOutcome::Rejected, 'invalid_recipient'], [$result->outcome, $result->reason]);
        $this->assertSame(0, ProviderMessage::query()->count());
    }

    public function test_five_500s_in_a_row_stay_uncertain_and_never_duplicate(): void
    {
        $this->scenario(...array_fill(0, 5, Outcome::ServerErrorBeforeStore));

        $outcomes = [];
        $previousWasUncertain = false;

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $result = $this->attempt($previousWasUncertain);
            $outcomes[] = $result->outcome;
            $previousWasUncertain = $result->outcome === SendOutcome::Uncertain;
        }

        $this->assertSame(array_fill(0, 5, SendOutcome::Uncertain), $outcomes);
        $this->assertSame(0, ProviderMessage::query()->count());
        $this->assertStoredOnce($this->attempt(previousWasUncertain: true), 'once the provider recovers');
    }

    public function test_no_connection_means_not_sent_then_sent_when_the_provider_is_back(): void
    {
        $this->providerDown = true;
        $first = $this->attempt();

        $this->providerDown = false;
        $second = $this->attempt();

        $this->assertSame([SendOutcome::NotSent, 'connection_failed'], [$first->outcome, $first->reason]);
        $this->assertStoredOnce($second);
    }

    public function test_a_scenario_only_affects_its_own_recipient(): void
    {
        $this->scenario(Outcome::RateLimited);
        $other = OutgoingMessage::sms('delivery-2', '+905559999999', 'Merhaba Can');

        $this->assertSame(SendOutcome::Sent, $this->app->make(DeliveryAttempt::class)->run($other)->outcome);
        $this->assertSame(SendOutcome::RateLimited, $this->attempt()->outcome);
    }

    private function scenario(Outcome ...$outcomes): void
    {
        $this->app->make(Scenarios::class)->queue(self::PHONE, $outcomes);
    }

    private function attempt(bool $previousWasUncertain = false): SendResult
    {
        return $this->app->make(DeliveryAttempt::class)->run($this->message, $previousWasUncertain);
    }

    private function assertStoredOnce(SendResult $result, string $message = ''): void
    {
        $stored = ProviderMessage::query()->where('idempotency_key', 'delivery-1')->get();

        $this->assertSame(SendOutcome::Sent, $result->outcome, $message);
        $this->assertCount(1, $stored, $message);
        $this->assertSame($stored->sole()->id, $result->providerMessageId, $message);
    }

    private function sendRequests(): int
    {
        return Http::recorded(fn (Request $request) => $request->method() === 'POST')->count();
    }
}
