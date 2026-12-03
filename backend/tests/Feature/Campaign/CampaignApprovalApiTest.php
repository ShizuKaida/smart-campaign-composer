<?php

namespace Tests\Feature\Campaign;

use App\Domain\Content\AudienceRecipients;
use App\Enums\CampaignStatus;
use App\Enums\CustomerEventType;
use App\Enums\DeliveryStatus;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Customer;
use App\Models\CustomerEvent;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsReadyCampaigns;
use Tests\Concerns\BuildsSegmentRules;
use Tests\Concerns\MakesSpaRequests;
use Tests\TestCase;

/**
 * Approval, the send plan, the lock after approval and cancelling (D-41, D-84).
 */
class CampaignApprovalApiTest extends TestCase
{
    use BuildsReadyCampaigns, BuildsSegmentRules, MakesSpaRequests, RefreshDatabase;

    private User $user;

    private Campaign $campaign;

    private Customer $both;

    private Customer $emailOnly;

    protected function setUp(): void
    {
        parent::setUp();

        // Noon in Turkey, outside the default quiet hours.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00', 'Europe/Istanbul'));

        $this->user = User::factory()->create();
        $this->campaign = $this->readyCampaign();
        $this->both = Customer::factory()->create(['first_name' => 'Ayşe', 'city' => 'İstanbul']);
        $this->emailOnly = Customer::factory()->create(['first_name' => 'Can', 'city' => 'İstanbul', 'sms_opt_in' => false]);
        Customer::factory()->withoutConsent()->create(['city' => 'İstanbul']);
        Customer::factory()->create(['city' => 'Ankara']);
    }

    public function test_send_endpoints_require_login(): void
    {
        $base = "/api/campaigns/{$this->campaign->id}";

        $this->postJson("{$base}/plan", [], $this->spaHeaders())->assertUnauthorized();
        $this->postJson("{$base}/approve", [], $this->spaHeaders())->assertUnauthorized();
        $this->postJson("{$base}/cancel", [], $this->spaHeaders())->assertUnauthorized();
        $this->postJson("{$base}/retry-failed", [], $this->spaHeaders())->assertUnauthorized();
        $this->getJson("{$base}/deliveries/summary", $this->spaHeaders())->assertUnauthorized();
        $this->getJson("{$base}/deliveries/not-sent", $this->spaHeaders())->assertUnauthorized();
    }

    public function test_the_plan_shows_when_quiet_hours_move_the_start(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 23:30', 'Europe/Istanbul'));

        $this->api('POST', 'plan', ['mode' => 'immediate'])
            ->assertOk()
            ->assertJsonPath('data.send_at', CarbonImmutable::parse('2026-12-02 09:00', 'Europe/Istanbul')->utc()->toIso8601String())
            ->assertJsonPath('data.shifted_by_quiet_hours', true);

        $this->api('POST', 'plan', ['mode' => 'immediate', 'quiet_start' => '00:00', 'quiet_end' => '00:00'])
            ->assertJsonPath('data.shifted_by_quiet_hours', false);
    }

    public function test_the_send_settings_are_validated(): void
    {
        $this->api('POST', 'approve', ['mode' => 'later'])->assertUnprocessable()->assertJsonValidationErrors('mode');
        $this->api('POST', 'approve', ['mode' => 'scheduled'])->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        $this->api('POST', 'approve', ['mode' => 'scheduled', 'starts_at' => now()->subHour()->toIso8601String()])
            ->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        $this->api('POST', 'approve', ['mode' => 'immediate', 'quiet_start' => '25:00', 'quiet_end' => '09:00'])
            ->assertUnprocessable()->assertJsonValidationErrors('quiet_start');

        $this->assertSame(CampaignStatus::ContentReady, $this->campaign->refresh()->status);
    }

    public function test_approval_fixes_the_recipients_and_creates_one_message_per_channel_with_consent(): void
    {
        $startsAt = CarbonImmutable::parse('2026-12-01 15:00', 'Europe/Istanbul');

        $this->api('POST', 'approve', ['mode' => 'scheduled', 'starts_at' => $startsAt->toIso8601String(), 'quiet_start' => '23:00', 'quiet_end' => '08:00'])
            ->assertOk()
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.sending.mode', 'scheduled')
            ->assertJsonPath('data.sending.starts_at', $startsAt->utc()->toIso8601String())
            ->assertJsonPath('data.sending.quiet_start', '23:00')
            ->assertJsonPath('data.sending.quiet_end', '08:00')
            ->assertJsonPath('data.sending.recipients', 2)
            ->assertJsonPath('data.sending.messages', ['email' => 2, 'sms' => 1]);

        $campaign = $this->campaign->refresh();
        $this->assertSame($this->user->id, $campaign->approved_by);
        $this->assertEqualsCanonicalizing([$this->both->id, $this->emailOnly->id], CampaignRecipient::query()->pluck('customer_id')->all());

        $deliveries = Delivery::query()->get();
        $this->assertEqualsCanonicalizing(
            ["{$this->both->id}:sms", "{$this->both->id}:email", "{$this->emailOnly->id}:email"],
            $deliveries->map(fn (Delivery $delivery) => "{$delivery->customer_id}:{$delivery->channel->value}")->all(),
        );
        $this->assertTrue($deliveries->every(fn (Delivery $delivery) => $delivery->status === DeliveryStatus::Scheduled
            && $delivery->send_at->equalTo($startsAt)
            && $delivery->next_attempt_at->equalTo($startsAt)
            && $delivery->attempts === 0));
    }

    public function test_approval_fixes_each_recipients_products_for_the_email(): void
    {
        [$older, $newer] = Product::factory()->count(2)->create()->all();

        foreach ([[$older, 3], [$newer, 1]] as [$product, $daysAgo]) {
            CustomerEvent::factory()->create([
                'customer_id' => $this->both->id,
                'type' => CustomerEventType::CartAdd,
                'product_id' => $product->id,
                'occurred_at' => now()->subDays($daysAgo),
            ]);
        }

        $this->api('POST', 'approve', ['mode' => 'immediate'])->assertOk();
        // Buying a product after approval does not change the email that was approved (D-41).
        Order::factory()->withProducts([$newer])->create(['customer_id' => $this->both->id, 'placed_at' => now()]);

        $this->assertSame([$newer->id, $older->id], CampaignRecipient::query()->where('customer_id', $this->both->id)->sole()->product_ids);
        $this->assertSame([], CampaignRecipient::query()->where('customer_id', $this->emailOnly->id)->sole()->product_ids);

        $delivery = Delivery::query()->where('customer_id', $this->both->id)->where('channel', 'email')->sole();
        $recipient = $this->app->make(AudienceRecipients::class)->forDelivery($delivery);
        $this->assertSame([$newer->name, $older->name], array_map(fn ($product) => $product->name, $recipient->products));
    }

    public function test_the_messages_that_were_not_sent_are_listed_with_their_recipients(): void
    {
        $this->api('POST', 'approve', ['mode' => 'immediate'])->assertOk();
        $this->both->update(['last_name' => 'Yılmaz', 'phone' => '+905551110001']);
        $message = fn (Customer $customer, string $channel) => Delivery::query()->where('customer_id', $customer->id)->where('channel', $channel)->sole();
        $message($this->both, 'sms')->update(['status' => DeliveryStatus::Failed, 'last_reason' => 'invalid_recipient', 'attempts' => 1, 'failed_at' => now()]);
        $message($this->emailOnly, 'email')->update(['status' => DeliveryStatus::Skipped, 'last_reason' => 'consent_withdrawn']);
        $message($this->both, 'email')->update(['status' => DeliveryStatus::Sent, 'sent_at' => now()]);

        $this->api('GET', 'deliveries/not-sent')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);

        $this->api('GET', 'deliveries/not-sent?channel=sms')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.channel', 'sms')
            ->assertJsonPath('data.0.status', 'failed')
            ->assertJsonPath('data.0.reason', 'invalid_recipient')
            ->assertJsonPath('data.0.recipient', ['first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'address' => '+905551110001']);

        $this->api('GET', 'deliveries/not-sent?channel=push')->assertUnprocessable();
    }

    public function test_approving_again_does_not_create_more_messages(): void
    {
        $this->api('POST', 'approve', ['mode' => 'immediate'])->assertOk();
        $this->api('POST', 'approve', ['mode' => 'immediate'])->assertOk()->assertJsonPath('data.status', 'scheduled');

        $this->assertSame(3, Delivery::query()->count());
        $this->assertSame(2, CampaignRecipient::query()->count());
    }

    public function test_a_text_over_the_limit_for_any_recipient_blocks_approval(): void
    {
        Customer::factory()->create(['first_name' => str_repeat('Ş', 150), 'city' => 'İstanbul']);

        $this->api('POST', 'approve', ['mode' => 'immediate'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'approval_blocked')
            ->assertJsonPath('error.params.errors.0.path', 'sms.text')
            ->assertJsonPath('error.params.errors.0.code', 'text_too_long')
            ->assertJsonPath('error.params.errors.0.params.recipients', 1);

        $this->assertSame(CampaignStatus::ContentReady, $this->campaign->refresh()->status);
        $this->assertSame(0, Delivery::query()->count());
        $this->assertSame(0, CampaignRecipient::query()->count());
    }

    public function test_content_stored_before_a_rule_existed_is_checked_again_at_approval(): void
    {
        $this->campaign->contents()->where('channel', 'email')->update(['fields' => [
            'subject' => '{{first_name}}, sepetin seni bekliyor',
            'preheader' => 'Kısa bir süre için.',
            'headline' => 'Sepetin seni bekliyor',
            'paragraphs' => ['{{city}}\'deki fırsatlar seni bekliyor.'],
            'button_text' => 'Sepete git',
        ]]);

        $this->api('POST', 'approve', ['mode' => 'immediate'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'approval_blocked')
            ->assertJsonPath('error.params.errors.0.path', 'email.paragraphs[0]')
            ->assertJsonPath('error.params.errors.0.code', 'suffix_after_placeholder');

        $this->assertSame(0, Delivery::query()->count());
    }

    public function test_only_a_campaign_with_ready_content_can_be_approved(): void
    {
        $this->campaign->update(['status' => CampaignStatus::AudienceReady]);

        $this->api('POST', 'approve', ['mode' => 'immediate'])
            ->assertConflict()
            ->assertJsonPath('error.code', 'campaign_not_ready');
    }

    public function test_an_empty_audience_cannot_be_approved(): void
    {
        Customer::query()->update(['city' => 'Ankara']);

        $this->api('POST', 'approve', ['mode' => 'immediate'])->assertUnprocessable()->assertJsonPath('error.code', 'no_recipients');
        $this->assertSame(CampaignStatus::ContentReady, $this->campaign->refresh()->status);
    }

    public function test_after_approval_the_rule_content_and_link_are_locked(): void
    {
        $this->api('POST', 'approve', ['mode' => 'immediate'])->assertOk();

        $this->api('PUT', 'segment', ['rule' => $this->group('all', $this->attribute('city', 'in', ['Ankara']))])
            ->assertConflict()->assertJsonPath('error.code', 'campaign_locked');
        $this->api('POST', 'segment/generate')->assertConflict();
        $this->api('PUT', 'link', ['type' => 'cart'])->assertConflict();
        $this->api('PUT', 'contents/sms', ['fields' => ['text' => 'Yeni metin {{link}}']])->assertConflict();
        $this->api('POST', 'contents/email/generate')->assertConflict();

        $this->api('POST', 'contents/sms/preview', ['fields' => ['text' => 'Merhaba {{first_name}} {{link}}']])->assertOk();
    }

    public function test_cancelling_stops_the_messages_that_were_not_sent(): void
    {
        $this->api('POST', 'cancel')->assertConflict()->assertJsonPath('error.code', 'campaign_not_cancellable');

        $this->api('POST', 'approve', ['mode' => 'scheduled', 'starts_at' => now()->addHour()->toIso8601String()])->assertOk();
        Delivery::query()->where('channel', 'email')->limit(1)->update(['status' => DeliveryStatus::Sent]);

        $this->api('POST', 'cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.sending.cancelled_at', now()->toIso8601String());
        $this->api('POST', 'cancel')->assertOk();

        $this->assertSame(
            ['cancelled' => 2, 'sent' => 1],
            Delivery::query()->toBase()->selectRaw('status, count(*) as count')->groupBy('status')->orderBy('status')->pluck('count', 'status')->all(),
        );
    }

    public function test_the_summary_counts_messages_by_status_and_channel(): void
    {
        $this->api('POST', 'approve', ['mode' => 'immediate'])->assertOk();
        Delivery::query()->where('channel', 'sms')->update(['status' => DeliveryStatus::Sent, 'sent_at' => now()]);

        $this->api('GET', 'deliveries/summary')
            ->assertOk()
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.deliveries.total', 3)
            ->assertJsonPath('data.deliveries.statuses.scheduled', 2)
            ->assertJsonPath('data.deliveries.statuses.sent', 1)
            ->assertJsonPath('data.deliveries.channels.sms.sent', 1)
            ->assertJsonPath('data.deliveries.channels.email.scheduled', 2)
            ->assertJsonPath('data.deliveries.channels.email.failed', 0)
            ->assertJsonPath('data.last_sent_at', now()->toIso8601String())
            ->assertJsonPath('data.rate_per_second', 100);
    }

    public function test_messages_that_ran_out_of_attempts_are_tried_again_through_the_api(): void
    {
        $this->api('POST', 'retry-failed')->assertConflict()->assertJsonPath('error.code', 'campaign_not_retryable');

        $this->api('POST', 'approve', ['mode' => 'immediate'])->assertOk();
        Delivery::query()->where('channel', 'sms')->update(['status' => DeliveryStatus::Failed, 'last_outcome' => 'not_sent', 'failed_at' => now()]);
        Delivery::query()->where('customer_id', $this->emailOnly->id)->update(['status' => DeliveryStatus::Failed, 'last_outcome' => 'rejected', 'failed_at' => now()]);

        $this->api('GET', 'deliveries/summary')->assertJsonPath('data.retryable', 1);
        $this->api('POST', 'retry-failed')->assertOk()->assertJsonPath('data.retried', 1);
        $this->api('GET', 'deliveries/summary')
            ->assertJsonPath('data.retryable', 0)
            ->assertJsonPath('data.deliveries.statuses.retry_wait', 1)
            ->assertJsonPath('data.deliveries.statuses.failed', 1);
    }

    public function test_a_cancelled_campaign_offers_nothing_to_try_again(): void
    {
        $this->api('POST', 'approve', ['mode' => 'scheduled', 'starts_at' => now()->addHour()->toIso8601String()])->assertOk();
        Delivery::query()->where('channel', 'sms')->update(['status' => DeliveryStatus::Failed, 'last_outcome' => 'not_sent', 'failed_at' => now()]);
        $this->api('POST', 'cancel')->assertOk();

        $this->api('GET', 'deliveries/summary')->assertJsonPath('data.retryable', 0);
        $this->actingAs($this->user, 'web')->getJson('/api/dashboard', $this->spaHeaders())
            ->assertJsonPath('data.campaigns.0.status', 'cancelled')
            ->assertJsonPath('data.campaigns.0.retryable', 0);
        $this->api('POST', 'retry-failed')->assertConflict()->assertJsonPath('error.code', 'campaign_not_retryable');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function api(string $method, string $path, array $data = []): TestResponse
    {
        return $this->actingAs($this->user, 'web')->json($method, "/api/campaigns/{$this->campaign->id}/{$path}", $data, $this->spaHeaders());
    }
}
