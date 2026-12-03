<?php

namespace Tests\Feature\Delivery;

use App\Domain\Campaign\CampaignApproval;
use App\Domain\Campaign\CampaignBlocked;
use App\Domain\Campaign\CampaignService;
use App\Domain\Content\ContentPreview;
use App\Domain\Delivery\DeliverySender;
use App\Domain\Delivery\Dispatcher;
use App\Domain\Delivery\SendRateLimiter;
use App\Domain\Scheduling\QuietHours;
use App\Enums\CampaignStatus;
use App\Enums\Channel;
use App\Enums\CustomerEventType;
use App\Enums\DeliveryStatus;
use App\Enums\LinkType;
use App\Enums\SendMode;
use App\Jobs\SendDelivery;
use App\MockProvider\Outcome;
use App\MockProvider\ProviderMessage;
use App\MockProvider\Scenarios;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\CustomerEvent;
use App\Models\Delivery;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsReadyCampaigns;
use Tests\Concerns\RoutesHttpToMockProvider;
use Tests\TestCase;

/**
 * From approval to the provider (D-18, D-41, D-42, D-83, D-84): the dispatcher queues due messages, the job sends them
 * to the mock provider's routes, and each scenario checks the message's final state and that the provider has it at
 * most once. Jobs run synchronously; time moves with `travel`.
 */
class DeliveryFlowTest extends TestCase
{
    use BuildsReadyCampaigns, RefreshDatabase, RoutesHttpToMockProvider;

    protected array $connectionsToTransact = [null, 'provider'];

    private Customer $ayse;

    private Customer $can;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00', 'Europe/Istanbul'));
        $this->routeHttpToMockProvider();
        $this->app->make(SendRateLimiter::class)->reset(Channel::Sms);
        $this->app->make(SendRateLimiter::class)->reset(Channel::Email);

        $this->ayse = Customer::factory()->create(['first_name' => 'Ayşe', 'phone' => '+905551110001', 'city' => 'İstanbul']);
        $this->can = Customer::factory()->create(['first_name' => 'Can', 'phone' => '+905551110002', 'city' => 'İstanbul']);
    }

    public function test_an_approved_campaign_is_sent_once_to_everyone_and_completes(): void
    {
        $campaign = $this->approve($this->readyCampaign());

        $this->assertSame(['sms' => 2, 'email' => 2], $this->tick());

        $this->assertSame(['sent' => 4], $this->statuses());
        $this->assertSame(CampaignStatus::Completed, $campaign->refresh()->status);
        $this->assertNotNull($campaign->completed_at);

        $this->assertSame(4, ProviderMessage::query()->count());
        $sms = ProviderMessage::query()->where('to', '+905551110001')->sole();
        $this->assertSame('Ayşe, sepetin seni bekliyor: https://shop.example.com', $sms->text);
        $this->assertSame(Delivery::query()->where('customer_id', $this->ayse->id)->where('channel', 'sms')->value('id'), $sms->idempotency_key);
        $metadata = $sms->metadata;
        ksort($metadata);
        $this->assertSame([
            'campaign_id' => $campaign->id,
            'campaign_name' => null,
            'delivery_id' => $sms->idempotency_key,
            'recipient_name' => "{$this->ayse->first_name} {$this->ayse->last_name}",
        ], $metadata, 'the inbox can name the campaign and the recipient');
        $this->assertTrue(Delivery::query()->get()->every(fn (Delivery $delivery) => $delivery->attempts === 1 && $delivery->provider_message_id !== null));
    }

    public function test_nothing_goes_out_before_the_send_time(): void
    {
        $this->approve($this->readyCampaign(['sms']), SendMode::Scheduled, CarbonImmutable::now()->addHours(2));

        $this->assertSame(['sms' => 0, 'email' => 0], $this->tick());
        $this->travel(2)->hours();
        $this->assertSame(['sms' => 2, 'email' => 0], $this->tick());
        $this->assertSame(['sent' => 2], $this->statuses());
    }

    public function test_quiet_hours_hold_an_immediate_campaign_until_morning(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 23:00', 'Europe/Istanbul'));
        $this->approve($this->readyCampaign(['sms']));

        $this->travelTo(CarbonImmutable::parse('2026-12-02 08:59', 'Europe/Istanbul'));
        $this->assertSame(0, $this->tick()['sms']);

        $this->travelTo(CarbonImmutable::parse('2026-12-02 09:00', 'Europe/Istanbul'));
        $this->assertSame(2, $this->tick()['sms']);
    }

    public function test_consent_withdrawn_after_approval_is_respected_right_before_sending(): void
    {
        $this->approve($this->readyCampaign(['sms']));
        $this->can->update(['sms_opt_in' => false]);

        $this->tick();

        $this->assertSame(['sent' => 1, 'skipped' => 1], $this->statuses());
        $this->assertSame('consent_withdrawn', Delivery::query()->where('customer_id', $this->can->id)->value('last_reason'));
        $this->assertSame(0, ProviderMessage::query()->where('to', '+905551110002')->count());
    }

    public function test_a_name_that_no_longer_fits_fails_the_message_instead_of_shortening_it(): void
    {
        $this->approve($this->readyCampaign(['sms']));
        $this->can->update(['first_name' => str_repeat('Ğ', 150)]);

        $this->tick();

        $failed = Delivery::query()->where('customer_id', $this->can->id)->sole();
        $this->assertSame([DeliveryStatus::Failed, 'text_too_long', 0], [$failed->status, $failed->last_reason, $failed->attempts]);
        $this->assertSame(0, ProviderMessage::query()->where('to', '+905551110002')->count());
    }

    public function test_the_current_name_is_used_but_the_product_stays_the_one_fixed_at_approval(): void
    {
        $phone = Product::factory()->create();
        $lipstick = Product::factory()->create();
        $this->cartAdd($this->ayse, $phone, minutesAgo: 60);

        $campaign = $this->readyCampaign(['sms']);
        $campaign->update(['link_type' => LinkType::Product]);
        $this->approve($campaign);

        $this->ayse->update(['first_name' => 'Ayşegül']);
        $this->cartAdd($this->ayse, $lipstick, minutesAgo: 0);
        $this->tick();

        $this->assertSame(
            "Ayşegül, sepetin seni bekliyor: https://shop.example.com/productDetails?productId={$phone->id}",
            ProviderMessage::query()->where('to', '+905551110001')->sole()->text,
        );
    }

    public function test_the_preview_of_an_approved_campaign_shows_what_is_sent(): void
    {
        $phone = Product::factory()->create();
        $lipstick = Product::factory()->create();
        $this->cartAdd($this->ayse, $phone, minutesAgo: 60);

        $campaign = $this->readyCampaign(['sms']);
        $campaign->update(['link_type' => LinkType::Product]);
        $this->approve($campaign);

        // After approval the customer adds another product and a new customer joins the audience.
        $this->cartAdd($this->ayse, $lipstick, minutesAgo: 0);
        Customer::factory()->create(['city' => 'İstanbul']);

        $preview = $this->app->make(ContentPreview::class);
        $sample = $preview->recipient($campaign->refresh(), Channel::Sms, $this->ayse->id);
        $result = $preview->preview($campaign, Channel::Sms, $campaign->contents()->sole()->fields, $sample);

        $expected = "Ayşe, sepetin seni bekliyor: https://shop.example.com/productDetails?productId={$phone->id}";
        $this->assertSame($expected, $result['message']['text'], 'the product fixed at approval, not the newer one');
        $this->assertSame(2, $result['recipients'], 'the recipients fixed at approval');

        $this->tick();
        $this->assertSame($expected, ProviderMessage::query()->where('to', $this->ayse->phone)->sole()->text);
    }

    public function test_a_rate_limit_waits_without_using_an_attempt(): void
    {
        $this->approve($this->readyCampaign(['sms']));
        $this->scenario($this->ayse, Outcome::RateLimited);

        $this->tick();
        $waiting = $this->delivery($this->ayse);
        $this->assertSame([DeliveryStatus::RetryWait, 0, 'rate_limited'], [$waiting->status, $waiting->attempts, $waiting->last_outcome]);
        $this->assertSame(0, $this->tick()['sms'], 'not before Retry-After');

        $this->travel(1)->seconds();
        $this->tick();
        $this->assertSame([DeliveryStatus::Sent, 1], [$this->delivery($this->ayse)->status, $this->delivery($this->ayse)->attempts]);
    }

    public function test_a_500_after_the_provider_stored_the_message_is_looked_up_and_not_sent_twice(): void
    {
        $this->approve($this->readyCampaign(['sms']));
        $this->scenario($this->ayse, Outcome::ServerErrorAfterStore);

        $this->tick();
        $uncertain = $this->delivery($this->ayse);
        $this->assertSame([DeliveryStatus::RetryWait, 1, 'uncertain'], [$uncertain->status, $uncertain->attempts, $uncertain->last_outcome]);
        $this->assertEqualsWithDelta(5, now()->diffInSeconds($uncertain->next_attempt_at), 1, 'first backoff is about 5 s');

        $this->travel(7)->seconds();
        $this->tick();

        $sent = $this->delivery($this->ayse);
        $this->assertSame([DeliveryStatus::Sent, 1, 'found_after_uncertain'], [$sent->status, $sent->attempts, $sent->last_reason], 'asking is not a send attempt');
        $this->assertSame(1, ProviderMessage::query()->where('to', '+905551110001')->count());
        $this->assertSame(1, $this->sendRequestsTo('+905551110001'), 'the second attempt only asked');
    }

    public function test_after_five_failed_attempts_the_message_fails(): void
    {
        $this->approve($this->readyCampaign(['sms']));
        $this->scenario($this->ayse, ...array_fill(0, 5, Outcome::Unavailable));

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->tick();
            $this->assertSame($attempt, $this->delivery($this->ayse)->attempts);
            $this->travel(13)->minutes();
        }

        $failed = $this->delivery($this->ayse);
        $this->assertSame([DeliveryStatus::Failed, 'not_sent'], [$failed->status, $failed->last_outcome]);
        $this->assertNotNull($failed->failed_at);
        $this->assertSame(0, $this->tick()['sms']);
        $this->assertSame(CampaignStatus::Completed, Campaign::query()->sole()->status);
    }

    public function test_an_invalid_number_fails_at_once(): void
    {
        $this->approve($this->readyCampaign(['sms']));
        $this->scenario($this->ayse, Outcome::InvalidRecipient);

        $this->tick();

        $failed = $this->delivery($this->ayse);
        $this->assertSame([DeliveryStatus::Failed, 1, 'invalid_recipient'], [$failed->status, $failed->attempts, $failed->last_reason]);
    }

    public function test_a_second_worker_with_the_same_message_does_nothing(): void
    {
        Queue::fake();
        $this->approve($this->readyCampaign(['sms']));
        $this->tick();
        $id = $this->delivery($this->ayse)->id;

        $sender = $this->app->make(DeliverySender::class);
        $sender->send($id);
        $sender->send($id);

        $this->assertSame(1, $this->delivery($this->ayse)->attempts);
        $this->assertSame(1, $this->sendRequestsTo('+905551110001'));
    }

    public function test_a_channel_queue_never_holds_more_than_one_second_of_the_rate(): void
    {
        Queue::fake();
        config(['delivery.rate_per_second' => 1]);
        $this->approve($this->readyCampaign());

        $this->assertSame(['sms' => 1, 'email' => 1], $this->tick());
        Queue::assertPushedOn('sms', SendDelivery::class);
        Queue::assertPushedOn('email', SendDelivery::class);
        Queue::assertPushed(SendDelivery::class, 2);

        $this->assertSame(['sms' => 0, 'email' => 0], $this->tick(), 'the queued ones are not taken yet');

        $this->app->make(DeliverySender::class)->send(Delivery::query()->where('channel', 'sms')->where('status', 'queued')->value('id'));
        $this->assertSame(['sms' => 1, 'email' => 0], $this->tick());
    }

    public function test_a_message_a_worker_lost_while_sending_is_asked_about_before_sending_again(): void
    {
        Queue::fake();
        $this->approve($this->readyCampaign(['sms']));
        $this->tick();
        Delivery::query()->update(['status' => DeliveryStatus::Sending, 'attempts' => 1, 'claimed_at' => now()]);
        Queue::fake();

        $this->travel(3)->minutes();
        $this->assertSame(2, $this->tick()['sms']);

        $lost = $this->delivery($this->ayse);
        $this->assertSame([DeliveryStatus::Queued, 'uncertain', 'worker_lost'], [$lost->status, $lost->last_outcome, $lost->last_reason]);

        $this->app->make(DeliverySender::class)->send($lost->id);

        $this->assertSame([DeliveryStatus::Sent, 2], [$this->delivery($this->ayse)->status, $this->delivery($this->ayse)->attempts]);
        $this->assertSame(1, Http::recorded(fn (Request $request) => $request->method() === 'GET')->count(), 'it asked first');
    }

    public function test_a_lost_queue_job_is_queued_again(): void
    {
        Queue::fake();
        $this->approve($this->readyCampaign(['sms']));
        $this->tick();

        $this->travel(4)->minutes();
        $this->assertSame(0, $this->tick()['sms'], 'still within the wait');

        $this->travel(2)->minutes();
        $this->assertSame(2, $this->tick()['sms']);
        Queue::assertPushed(SendDelivery::class, 4);
    }

    public function test_cancelled_messages_are_not_sent(): void
    {
        $campaign = $this->approve($this->readyCampaign(['sms']), SendMode::Scheduled, CarbonImmutable::now()->addHour());
        $this->app->make(CampaignService::class)->cancel($campaign);

        $this->travel(2)->hours();
        $this->tick();

        $this->assertSame(['cancelled' => 2], $this->statuses());
        $this->assertSame(0, ProviderMessage::query()->count());
        $this->assertSame(CampaignStatus::Cancelled, $campaign->refresh()->status);
    }

    public function test_a_message_not_sent_during_a_cancel_is_not_sent_again(): void
    {
        $campaign = $this->approve($this->readyCampaign(['sms']));
        $this->scenario($this->ayse, Outcome::Unavailable);
        $this->cancelDuringCallTo($this->ayse, $campaign);

        $this->tick();
        $this->travel(1)->minutes();
        $this->tick();

        $this->assertSame(DeliveryStatus::Cancelled, $this->delivery($this->ayse)->status);
        $this->assertSame(0, ProviderMessage::query()->where('to', $this->ayse->phone)->count());
    }

    public function test_a_lost_worker_of_a_cancelled_campaign_only_asks_the_provider(): void
    {
        Queue::fake();
        $campaign = $this->approve($this->readyCampaign(['sms']));
        $this->tick();
        Delivery::query()->where('customer_id', $this->ayse->id)->update(['status' => DeliveryStatus::Sending, 'attempts' => 1, 'claimed_at' => now()]);
        $this->app->make(CampaignService::class)->cancel($campaign);

        $this->travel(3)->minutes();
        $this->tick();
        $this->app->make(DeliverySender::class)->send($this->delivery($this->ayse)->id);

        $this->assertSame(DeliveryStatus::Cancelled, $this->delivery($this->ayse)->status);
        $this->assertSame(0, $this->sendRequestsTo($this->ayse->phone), 'it only asked whether the provider has it');
    }

    public function test_a_retry_that_falls_into_quiet_hours_waits_until_morning(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 21:59:58', 'Europe/Istanbul'));
        $this->approve($this->readyCampaign(['sms']));
        $this->scenario($this->ayse, Outcome::Unavailable);

        $this->tick();
        $this->assertEquals(CarbonImmutable::parse('2026-12-02 09:00', 'Europe/Istanbul'), $this->delivery($this->ayse)->next_attempt_at);

        $this->travelTo(CarbonImmutable::parse('2026-12-01 22:00:30', 'Europe/Istanbul'));
        $this->tick();
        $this->assertSame(0, ProviderMessage::query()->where('to', $this->ayse->phone)->count());

        $this->travelTo(CarbonImmutable::parse('2026-12-02 09:00', 'Europe/Istanbul'));
        $this->tick();
        $this->assertSame(DeliveryStatus::Sent, $this->delivery($this->ayse)->status);
    }

    public function test_a_job_that_runs_after_quiet_hours_began_waits_for_their_end(): void
    {
        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 21:59:59', 'Europe/Istanbul'));
        $this->approve($this->readyCampaign(['sms']));
        $this->tick();

        $this->travelTo(CarbonImmutable::parse('2026-12-01 22:00:01', 'Europe/Istanbul'));
        $this->app->make(DeliverySender::class)->send($this->delivery($this->ayse)->id);

        $waiting = $this->delivery($this->ayse);
        $this->assertSame([DeliveryStatus::Scheduled, 0], [$waiting->status, $waiting->attempts]);
        $this->assertEquals(CarbonImmutable::parse('2026-12-02 09:00', 'Europe/Istanbul'), $waiting->next_attempt_at);
        $this->assertSame(0, $this->sendRequestsTo($this->ayse->phone));
    }

    public function test_a_message_the_provider_already_has_counts_as_sent_even_if_consent_was_withdrawn(): void
    {
        $this->approve($this->readyCampaign(['sms']));
        $this->scenario($this->ayse, Outcome::ServerErrorAfterStore);
        $this->tick();
        $this->ayse->update(['sms_opt_in' => false]);

        $this->travel(7)->seconds();
        $this->tick();

        $sent = $this->delivery($this->ayse);
        $this->assertSame([DeliveryStatus::Sent, 'found_after_uncertain'], [$sent->status, $sent->last_reason]);
        $this->assertSame(1, ProviderMessage::query()->where('to', $this->ayse->phone)->count());
    }

    public function test_a_message_the_provider_does_not_have_is_skipped_when_consent_was_withdrawn(): void
    {
        $this->approve($this->readyCampaign(['sms']));
        $this->scenario($this->ayse, Outcome::ServerErrorBeforeStore);
        $this->tick();
        $this->ayse->update(['sms_opt_in' => false]);

        $this->travel(7)->seconds();
        $this->tick();

        $this->assertSame(DeliveryStatus::Skipped, $this->delivery($this->ayse)->status);
        $this->assertSame(0, ProviderMessage::query()->where('to', $this->ayse->phone)->count());
    }

    public function test_consent_withdrawn_while_the_provider_is_asked_is_respected(): void
    {
        $this->approve($this->readyCampaign(['sms']));
        $this->scenario($this->ayse, Outcome::ServerErrorBeforeStore);
        $this->tick();
        // The customer withdraws consent exactly while the worker asks the provider about the uncertain attempt.
        $this->whileProviderHandles = function (Request $request) {
            if ($request->method() === 'GET') {
                $this->whileProviderHandles = null;
                $this->ayse->update(['sms_opt_in' => false]);
            }
        };

        $this->travel(7)->seconds();
        $this->tick();

        $skipped = $this->delivery($this->ayse);
        $this->assertSame([DeliveryStatus::Skipped, 'consent_withdrawn'], [$skipped->status, $skipped->last_reason]);
        $this->assertSame(1, $this->sendRequestsTo($this->ayse->phone), 'not sent again');
    }

    public function test_when_the_provider_cannot_say_and_consent_was_withdrawn_it_asks_again_instead_of_guessing(): void
    {
        $this->approve($this->readyCampaign(['sms']));
        $this->scenario($this->ayse, Outcome::ServerErrorAfterStore);
        $this->tick();
        $this->ayse->update(['sms_opt_in' => false]);
        $this->lookupsFail = true;

        $this->travel(7)->seconds();
        $this->tick();

        $waiting = $this->delivery($this->ayse);
        $this->assertSame([DeliveryStatus::RetryWait, 2, 'uncertain', 'lookup_failed'], [$waiting->status, $waiting->attempts, $waiting->last_outcome, $waiting->last_reason]);
        $this->assertSame(1, $this->sendRequestsTo($this->ayse->phone), 'not sent again without consent');

        $this->lookupsFail = false;
        $this->travel(30)->seconds();
        $this->tick();
        $this->assertSame([DeliveryStatus::Sent, 'found_after_uncertain'], [$this->delivery($this->ayse)->status, $this->delivery($this->ayse)->last_reason]);
    }

    public function test_an_uncertain_call_during_a_cancel_is_settled_by_asking(): void
    {
        $campaign = $this->approve($this->readyCampaign(['sms']));
        $this->scenario($this->ayse, Outcome::ServerErrorAfterStore);
        $this->cancelDuringCallTo($this->ayse, $campaign);

        $this->tick();
        $this->assertSame([DeliveryStatus::RetryWait, 'uncertain'], [$this->delivery($this->ayse)->status, $this->delivery($this->ayse)->last_outcome]);

        $this->travel(7)->seconds();
        $this->tick();

        $this->assertSame([DeliveryStatus::Sent, 'found_after_uncertain'], [$this->delivery($this->ayse)->status, $this->delivery($this->ayse)->last_reason]);
        $this->assertSame(1, $this->sendRequestsTo($this->ayse->phone));
        $this->assertSame(CampaignStatus::Cancelled, $campaign->refresh()->status);
    }

    public function test_cancelling_asks_about_uncertain_messages_instead_of_cancelling_them_blindly(): void
    {
        $campaign = $this->approve($this->readyCampaign(['sms']));
        $this->scenario($this->ayse, Outcome::ServerErrorAfterStore);
        $this->scenario($this->can, Outcome::ServerErrorBeforeStore);
        $this->tick();

        $this->app->make(CampaignService::class)->cancel($campaign);
        $this->assertSame(['retry_wait' => 2], $this->statuses(), 'both may be at the provider');

        $this->tick();

        $this->assertSame(DeliveryStatus::Sent, $this->delivery($this->ayse)->status, 'the provider had it');
        $this->assertSame([DeliveryStatus::Cancelled, 'campaign_cancelled'], [$this->delivery($this->can)->status, $this->delivery($this->can)->last_reason]);
        $this->assertSame(1, $this->sendRequestsTo($this->can->phone), 'only the first call');
    }

    public function test_a_campaign_s_own_quiet_hours_apply_to_its_retries(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 13:59:58', 'Europe/Istanbul'));
        $this->app->make(CampaignApproval::class)->approve($this->readyCampaign(['sms']), User::factory()->create(), SendMode::Immediate, null, QuietHours::of('14:00', '15:00'));
        $this->scenario($this->ayse, Outcome::Unavailable);

        $this->tick();

        $this->assertEquals(CarbonImmutable::parse('2026-12-01 15:00', 'Europe/Istanbul'), $this->delivery($this->ayse)->next_attempt_at);
    }

    public function test_messages_that_ran_out_of_attempts_can_be_tried_again(): void
    {
        $campaign = $this->approve($this->readyCampaign(['sms']));
        $this->scenario($this->ayse, ...array_fill(0, 5, Outcome::Unavailable));
        $this->scenario($this->can, Outcome::InvalidRecipient);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->tick();
            $this->travel(13)->minutes();
        }

        $this->assertSame(CampaignStatus::Completed, $campaign->refresh()->status);
        $this->assertSame(1, $this->app->make(CampaignService::class)->retryFailed($campaign), 'the rejected number stays failed');

        $waiting = $this->delivery($this->ayse);
        $this->assertSame([DeliveryStatus::RetryWait, 0, null], [$waiting->status, $waiting->attempts, $waiting->failed_at]);
        $this->assertSame([CampaignStatus::Sending, null], [$campaign->refresh()->status, $campaign->completed_at]);

        $this->tick();

        $this->assertSame([DeliveryStatus::Sent, 1], [$this->delivery($this->ayse)->status, $this->delivery($this->ayse)->attempts]);
        $this->assertSame(DeliveryStatus::Failed, $this->delivery($this->can)->status);
        $this->assertSame(CampaignStatus::Completed, $campaign->refresh()->status);
    }

    public function test_a_retry_respects_quiet_hours_and_asks_about_uncertain_messages_first(): void
    {
        $campaign = $this->approve($this->readyCampaign(['sms']));
        $this->scenario($this->ayse, Outcome::ServerErrorAfterStore);
        $this->tick();
        // As if every attempt had been uncertain: the provider has the message, the application cannot know.
        Delivery::query()->where('customer_id', $this->ayse->id)->update(['status' => DeliveryStatus::Failed, 'attempts' => 5, 'failed_at' => now()]);

        $this->travelTo(CarbonImmutable::parse('2026-12-01 23:00', 'Europe/Istanbul'));
        $this->app->make(CampaignService::class)->retryFailed($campaign);
        $this->assertEquals(CarbonImmutable::parse('2026-12-02 09:00', 'Europe/Istanbul'), $this->delivery($this->ayse)->next_attempt_at);

        $this->travelTo(CarbonImmutable::parse('2026-12-02 09:00', 'Europe/Istanbul'));
        $this->tick();

        $this->assertSame([DeliveryStatus::Sent, 'found_after_uncertain'], [$this->delivery($this->ayse)->status, $this->delivery($this->ayse)->last_reason]);
        $this->assertSame(1, $this->sendRequestsTo($this->ayse->phone), 'asked, not sent again');
    }

    public function test_a_cancelled_campaign_cannot_be_tried_again(): void
    {
        $campaign = $this->approve($this->readyCampaign(['sms']), SendMode::Scheduled, CarbonImmutable::now()->addHour());
        $this->app->make(CampaignService::class)->cancel($campaign);

        try {
            $this->app->make(CampaignService::class)->retryFailed($campaign);
            $this->fail('A cancelled campaign was tried again.');
        } catch (CampaignBlocked $e) {
            $this->assertSame(['campaign_not_retryable', 409], [$e->errorCode, $e->status]);
        }
    }

    private function cancelDuringCallTo(Customer $customer, Campaign $campaign): void
    {
        $this->whileProviderHandles = function (Request $request) use ($customer, $campaign) {
            if ($request->method() === 'POST' && ($request->data()['to'] ?? null) === $customer->phone) {
                $this->whileProviderHandles = null;
                $this->app->make(CampaignService::class)->cancel($campaign);
            }
        };
    }

    private function approve(Campaign $campaign, SendMode $mode = SendMode::Immediate, ?CarbonImmutable $startsAt = null): Campaign
    {
        return $this->app->make(CampaignApproval::class)->approve($campaign, User::factory()->create(), $mode, $startsAt, QuietHours::defaults());
    }

    /**
     * @return array<string, int>
     */
    private function tick(): array
    {
        return $this->app->make(Dispatcher::class)->tick();
    }

    /**
     * @return array<string, int>
     */
    private function statuses(): array
    {
        return Delivery::query()->toBase()->selectRaw('status, count(*) as count')->groupBy('status')->orderBy('status')
            ->pluck('count', 'status')->map(fn ($count) => (int) $count)->all();
    }

    private function delivery(Customer $customer): Delivery
    {
        return Delivery::query()->where('customer_id', $customer->id)->sole();
    }

    private function scenario(Customer $customer, Outcome ...$outcomes): void
    {
        $this->app->make(Scenarios::class)->queue($customer->phone, $outcomes);
    }

    private function sendRequestsTo(string $phone): int
    {
        return Http::recorded(fn (Request $request) => $request->method() === 'POST' && ($request->data()['to'] ?? null) === $phone)->count();
    }

    private function cartAdd(Customer $customer, Product $product, int $minutesAgo): void
    {
        CustomerEvent::factory()->create([
            'customer_id' => $customer->id,
            'type' => CustomerEventType::CartAdd,
            'product_id' => $product->id,
            'occurred_at' => now()->subMinutes($minutesAgo),
        ]);
    }
}
