<?php

namespace Tests\Feature\MockProvider;

use App\MockProvider\Outcome;
use App\MockProvider\OutcomePicker;
use App\MockProvider\ProviderMessage;
use App\MockProvider\Scenarios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MockProviderApiTest extends TestCase
{
    use RefreshDatabase;

    /** The provider writes through its own connection; roll that back after each test too. */
    protected array $connectionsToTransact = [null, 'provider'];

    private const PHONE = '+905551234567';

    public function test_an_sms_is_accepted_and_kept_for_the_inbox(): void
    {
        $response = $this->sms('key-1', ['metadata' => ['campaign_id' => 'c-1', 'delivery_id' => 'key-1']]);

        $response->assertStatus(202)
            ->assertHeader('X-Mock-Outcome', 'accepted')
            ->assertHeaderMissing('Idempotent-Replayed')
            ->assertJsonPath('status', 'accepted')
            ->assertJsonPath('channel', 'sms');

        $message = ProviderMessage::query()->sole();
        $this->assertSame([$response->json('id'), 'key-1', self::PHONE, 'Merhaba', 'c-1'],
            [$message->id, $message->idempotency_key, $message->to, $message->text, $message->campaign_id]);
    }

    public function test_an_email_is_accepted_with_its_html(): void
    {
        $this->postJson('/v1/email', [
            'to' => 'ayse@example.com',
            'subject' => 'Fırsat',
            'preheader' => 'Kısa süre',
            'html' => '<p>Merhaba</p>',
        ], ['Idempotency-Key' => 'mail-1'])->assertStatus(202)->assertJsonPath('channel', 'email');

        $this->assertSame('<p>Merhaba</p>', ProviderMessage::query()->sole()->html);
    }

    public function test_the_same_key_returns_the_first_answer_without_storing_again(): void
    {
        $first = $this->sms('key-1');
        $second = $this->sms('key-1', ['text' => 'Başka metin']);

        $second->assertStatus(202)->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame($first->json('id'), $second->json('id'));
        $this->assertSame(1, ProviderMessage::query()->count());
        $this->assertSame('Merhaba', ProviderMessage::query()->sole()->text);
    }

    public function test_an_accepted_key_is_replayed_before_any_failure_is_simulated(): void
    {
        $first = $this->sms('key-1');
        $this->app->make(Scenarios::class)->queue(self::PHONE, [Outcome::InvalidRecipient]);

        $this->sms('key-1')->assertStatus(202)->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('id', $first->json('id'));
        $this->sms('key-2')->assertStatus(422);
        $this->assertSame(1, ProviderMessage::query()->count(), 'the scenario was left for the new key');
    }

    public function test_requests_need_a_key_and_valid_fields(): void
    {
        $this->postJson('/v1/sms', ['to' => self::PHONE, 'text' => 'Merhaba'])
            ->assertStatus(400)
            ->assertExactJson(['error' => ['code' => 'missing_idempotency_key']]);

        $this->sms('key-1', ['to' => '05551234567', 'text' => ''])
            ->assertUnprocessable()
            ->assertExactJson(['error' => ['code' => 'invalid_request', 'fields' => ['to', 'text']]]);

        $this->assertSame(0, ProviderMessage::query()->count());
    }

    public function test_a_lookup_finds_accepted_messages_only(): void
    {
        $id = $this->sms('key-1')->json('id');

        $this->getJson('/v1/messages/key-1')->assertOk()->assertJsonPath('id', $id);
        $this->getJson('/v1/messages/unknown-key')->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }

    public function test_each_outcome_answers_like_a_real_provider(): void
    {
        $cases = [
            [Outcome::RateLimited, 429, 'rate_limited', false],
            [Outcome::Unavailable, 503, 'unavailable', false],
            [Outcome::InvalidRecipient, 422, 'invalid_recipient', false],
            [Outcome::ServerErrorBeforeStore, 500, 'internal_error', false],
            [Outcome::ServerErrorAfterStore, 500, 'internal_error', true],
            [Outcome::TimeoutBeforeStore, 504, 'gateway_timeout', false],
            [Outcome::TimeoutAfterStore, 202, null, true],
        ];

        foreach ($cases as $index => [$outcome, $status, $code, $stored]) {
            $phone = '+90555000000'.$index;
            $this->app->make(Scenarios::class)->queue($phone, [$outcome]);

            $response = $this->sms("key-{$index}", ['to' => $phone]);

            $response->assertStatus($status)->assertHeader('X-Mock-Outcome', $outcome->value);
            $this->assertSame($code, $response->json('error.code'), $outcome->value);
            $this->assertSame($stored, ProviderMessage::query()->where('idempotency_key', "key-{$index}")->exists(), $outcome->value);
        }

        $this->sms('key-rate', ['to' => '+905550000099']);
        $this->app->make(Scenarios::class)->queue('+905550000099', [Outcome::RateLimited]);
        $this->sms('key-rate-2', ['to' => '+905550000099'])->assertHeader('Retry-After', '1');
    }

    public function test_scenarios_run_in_order_per_recipient_then_the_normal_behavior_returns(): void
    {
        $this->postJson('/mock/scenarios', ['to' => self::PHONE, 'outcomes' => ['rate_limited', 'unavailable']])
            ->assertCreated()
            ->assertJsonPath('queued', 2);

        $this->sms('other', ['to' => '+905559999999'])->assertStatus(202);
        $this->sms('key-1')->assertStatus(429);
        $this->sms('key-1')->assertStatus(503);
        $this->sms('key-1')->assertStatus(202);

        $this->postJson('/mock/scenarios', ['to' => self::PHONE, 'outcomes' => ['lost']])->assertUnprocessable();
        $this->postJson('/mock/scenarios', ['to' => self::PHONE, 'outcomes' => ['rate_limited']])->assertCreated();
        $this->deleteJson('/mock/scenarios')->assertNoContent();
        $this->sms('key-2')->assertStatus(202);
    }

    public function test_random_failures_follow_the_rates_and_invalid_addresses_stay_invalid(): void
    {
        config(['mock_provider.failures' => true, 'mock_provider.rates' => ['rate_limited' => 1.0], 'mock_provider.invalid_recipient_rate' => 0]);
        $this->sms('key-1')->assertStatus(429);

        config(['mock_provider.rates' => [], 'mock_provider.invalid_recipient_rate' => 1.0]);
        $this->sms('key-2')->assertStatus(422)->assertJsonPath('error.code', 'invalid_recipient');

        config(['mock_provider.invalid_recipient_rate' => 0.5]);
        $picker = $this->app->make(OutcomePicker::class);
        $verdicts = array_map(fn (int $i) => $picker->isInvalid("+90555000{$i}"), range(1000, 1099));
        $this->assertSame($verdicts, array_map(fn (int $i) => $picker->isInvalid("+90555000{$i}"), range(1000, 1099)), 'the same address always gets the same verdict');
        $this->assertContains(true, $verdicts);
        $this->assertContains(false, $verdicts);
    }

    public function test_the_inbox_lists_messages_newest_first_and_filters_them(): void
    {
        $this->sms('key-1', ['text' => 'İlk SMS', 'metadata' => ['campaign_id' => 'c-1']]);
        $this->postJson('/v1/email', ['to' => 'ayse@example.com', 'subject' => 'Email konusu', 'html' => '<p>x</p>'], ['Idempotency-Key' => 'mail-1']);

        $this->get('/')->assertOk()->assertSee('İlk SMS')->assertSee('Email konusu');
        $this->get('/?channel=email')->assertOk()->assertDontSee('İlk SMS')->assertSee('Email konusu');
        $this->get('/?campaign=c-1')->assertOk()->assertSee('İlk SMS')->assertDontSee('Email konusu');
    }

    public function test_the_inbox_names_the_campaign_and_the_recipient_the_application_sent(): void
    {
        $this->sms('key-1', ['metadata' => ['campaign_id' => 'c-1', 'campaign_name' => 'Sepet hatırlatma', 'recipient_name' => 'Ayşe Yılmaz']]);
        $this->sms('key-2', ['metadata' => ['campaign_id' => 'c-2', 'campaign_name' => null]]);
        $this->sms('key-3', ['metadata' => ['campaign_id' => 'c-3']]);

        $this->get('/')->assertOk()
            ->assertSee('Sepet hatırlatma')
            ->assertSee('Ayşe Yılmaz')
            ->assertSee('Adsız kampanya')
            // Sent before the application passed names: the ID is all the provider knows.
            ->assertSee('>c-3</span>', false)
            ->assertDontSee('>c-1</span>', false)
            // The name is only a title; filtering by campaign is done with the ID field.
            ->assertDontSee('campaign=c-1', false)
            // A CSS uppercase would turn "Email" into "EMAİL" on this Turkish page.
            ->assertDontSee('text-transform: uppercase', false);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function sms(string $key, array $overrides = []): TestResponse
    {
        return $this->postJson('/v1/sms', array_merge(['to' => self::PHONE, 'text' => 'Merhaba'], $overrides), ['Idempotency-Key' => $key]);
    }
}
