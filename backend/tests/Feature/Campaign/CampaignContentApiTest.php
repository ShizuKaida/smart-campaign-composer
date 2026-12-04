<?php

namespace Tests\Feature\Campaign;

use App\Domain\Llm\Fake\FakeLlmClient;
use App\Domain\Llm\LlmUnavailable;
use App\Enums\CampaignStatus;
use App\Enums\LinkType;
use App\Models\Campaign;
use App\Models\CampaignContent;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsContent;
use Tests\Concerns\BuildsSegmentRules;
use Tests\Concerns\MakesSpaRequests;
use Tests\TestCase;

class CampaignContentApiTest extends TestCase
{
    use BuildsContent, BuildsSegmentRules, MakesSpaRequests, RefreshDatabase;

    private User $user;

    private Campaign $campaign;

    private Customer $shortName;

    private Customer $longName;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->campaign = Campaign::factory()->create([
            'segment_rule' => $this->group('all', $this->attribute('city', 'in', ['İstanbul'])),
            'status' => CampaignStatus::AudienceReady,
            'link_type' => LinkType::Product,
        ]);
        $this->shortName = Customer::factory()->create(['first_name' => 'Ece<b>', 'last_name' => 'Su', 'city' => 'İstanbul']);
        $this->longName = Customer::factory()->create(['first_name' => 'Abdurrahmangazi', 'last_name' => 'Karamustafapaşaoğlu', 'city' => 'İstanbul']);
    }

    public function test_content_endpoints_require_login(): void
    {
        $base = "/api/campaigns/{$this->campaign->id}";

        $this->postJson("{$base}/contents/sms/generate", [], $this->spaHeaders())->assertUnauthorized();
        $this->postJson("{$base}/contents/sms/preview", [], $this->spaHeaders())->assertUnauthorized();
        $this->putJson("{$base}/contents/sms", [], $this->spaHeaders())->assertUnauthorized();
        $this->putJson("{$base}/link", [], $this->spaHeaders())->assertUnauthorized();
        $this->putJson("{$base}/offer", [], $this->spaHeaders())->assertUnauthorized();
        $this->getJson("{$base}/contents/email/preview", $this->spaHeaders())->assertUnauthorized();
    }

    public function test_generating_streams_the_text_and_stores_the_content(): void
    {
        $response = $this->api('post', "/api/campaigns/{$this->campaign->id}/contents/sms/generate");

        $response->assertOk();
        $this->assertStringStartsWith('text/event-stream', $response->headers->get('Content-Type'));
        $events = $this->events($response);
        $names = array_column($events, 'event');

        $this->assertSame('attempt', $names[0]);
        $this->assertSame('done', end($names));
        $this->assertGreaterThan(2, count(array_keys($names, 'delta')));
        $streamed = implode('', array_map(fn (array $event) => $event['data']['text'], array_filter($events, fn (array $event) => $event['event'] === 'delta')));

        $done = end($events)['data']['campaign'];
        $this->assertSame(json_decode($streamed, true), $done['contents']['sms']['fields']);
        $this->assertSame(['llm', 'fake', 'sms-v1'], [$done['contents']['sms']['source'], $done['contents']['sms']['generated_by'], $done['contents']['sms']['template_version']]);
        $this->assertSame('audience_ready', $done['status'], 'the email is still missing');

        $email = $this->events($this->api('post', "/api/campaigns/{$this->campaign->id}/contents/email/generate"));
        $this->assertSame('content_ready', end($email)['data']['campaign']['status']);
        $this->assertSame(1, $this->campaign->waves()->count());
    }

    public function test_generation_needs_an_audience_and_a_selected_channel(): void
    {
        $draft = Campaign::factory()->create();
        $smsOnly = Campaign::factory()->create(['channels' => ['sms'], 'segment_rule' => $this->campaign->segment_rule]);

        $this->api('post', "/api/campaigns/{$draft->id}/contents/sms/generate")
            ->assertStatus(409)
            ->assertExactJson(['error' => ['code' => 'audience_not_ready', 'params' => []]]);
        $this->api('post', "/api/campaigns/{$smsOnly->id}/contents/email/generate")
            ->assertUnprocessable()
            ->assertExactJson(['error' => ['code' => 'channel_not_selected', 'params' => ['channel' => 'email']]]);
        $this->api('post', "/api/campaigns/{$smsOnly->id}/contents/push/generate")->assertNotFound();
    }

    public function test_regenerated_content_replaces_the_saved_fields_and_can_be_edited_again(): void
    {
        foreach (['sms', 'email'] as $channel) {
            $uri = "/api/campaigns/{$this->campaign->id}/contents/{$channel}";
            $original = $channel === 'sms' ? $this->smsContent('İlk mesaj') : $this->emailContent(['subject' => 'İlk konu']);
            $generated = $channel === 'sms' ? $this->smsContent('Yeni mesaj') : $this->emailContent(['subject' => 'Yeni konu']);
            $edited = $channel === 'sms' ? $this->smsContent('Düzenlenmiş mesaj') : $this->emailContent(['subject' => 'Düzenlenmiş konu']);

            $this->api('put', $uri, ['fields' => $original])->assertOk();
            $this->app->make(FakeLlmClient::class)->queue(FakeLlmClient::answer($generated));

            $events = $this->events($this->api('post', "{$uri}/generate")->assertOk());
            $this->assertSame('done', end($events)['event']);
            $this->assertEquals($generated, end($events)['data']['campaign']['contents'][$channel]['fields']);
            $this->api('get', "/api/campaigns/{$this->campaign->id}")
                ->assertJsonPath("data.contents.{$channel}.source", 'llm')
                ->assertJsonPath("data.contents.{$channel}.fields", fn (array $fields) => $fields == $generated);

            $this->api('put', $uri, ['fields' => $edited])->assertOk();
            $this->api('get', "/api/campaigns/{$this->campaign->id}")
                ->assertJsonPath("data.contents.{$channel}.source", 'manual')
                ->assertJsonPath("data.contents.{$channel}.fields", fn (array $fields) => $fields == $edited);
            $this->assertSame(1, $this->campaign->contents()->where('channel', $channel)->count());
        }
    }

    public function test_generation_problems_arrive_as_error_events(): void
    {
        $bad = FakeLlmClient::answer($this->smsContent('<b>Merhaba</b>'));
        $this->app->make(FakeLlmClient::class)->queue(new LlmUnavailable('rate_limited'), $bad, $bad);

        $unavailable = $this->events($this->api('post', "/api/campaigns/{$this->campaign->id}/contents/sms/generate"));
        $failed = $this->events($this->api('post', "/api/campaigns/{$this->campaign->id}/contents/sms/generate"));

        $this->assertSame(['event' => 'error', 'data' => ['code' => 'llm_unavailable', 'params' => ['reason' => 'rate_limited']]], end($unavailable));
        $this->assertSame('error', end($failed)['event']);
        $this->assertSame('content_generation_failed', end($failed)['data']['code']);
        $this->assertSame('html_not_allowed', end($failed)['data']['params']['errors'][0]['code']);
        $this->assertSame(0, CampaignContent::query()->count());
    }

    public function test_edited_content_is_checked_like_generated_content(): void
    {
        $uri = "/api/campaigns/{$this->campaign->id}/contents/sms";

        $this->api('put', $uri, ['fields' => $this->smsContent()])
            ->assertOk()
            ->assertJsonPath('data.contents.sms.source', 'manual')
            ->assertJsonPath('data.contents.sms.generated_by', null);

        $this->api('put', $uri, ['fields' => $this->smsContent('Kodun {{coupon}}')])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_content')
            ->assertJsonPath('error.params.errors.0.code', 'unknown_variable');

        $this->api('put', $uri, ['fields' => $this->smsContent(str_repeat('a', 150).'{{first_name}}')])
            ->assertUnprocessable()
            ->assertJsonPath('error.params.errors.0', ['path' => 'text', 'code' => 'text_too_long', 'params' => [
                'limit' => 160, 'recipients' => 1, 'longest' => 165, 'shorten_by' => 5,
            ]]);

        $this->api('put', $uri, [])
            ->assertUnprocessable()
            ->assertJsonPath('error.params.errors.0.code', 'missing_content');

        $this->assertSame($this->smsContent(), CampaignContent::query()->sole()->fields, 'rejected edits change nothing');
    }

    public function test_the_preview_renders_a_sample_and_checks_every_recipient(): void
    {
        $uri = "/api/campaigns/{$this->campaign->id}/contents/sms/preview";
        $fields = ['fields' => $this->smsContent('{{first_name}} {{last_name}}: {{link}}')];

        $this->api('post', $uri, $fields)
            ->assertOk()
            ->assertJsonPath('data.recipients', 2)
            ->assertJsonPath('data.problems', [])
            ->assertJsonPath('data.limits', ['text' => ['limit' => 160, 'longest' => 61]])
            ->assertJsonPath('data.sample.customer_id', $this->longName->id)
            ->assertJsonPath('data.message.text', 'Abdurrahmangazi Karamustafapaşaoğlu: https://shop.example.com');

        $this->api('post', $uri, $fields + ['customer_id' => $this->shortName->id])
            ->assertOk()
            ->assertJsonPath('data.message.text', 'Ece<b> Su: https://shop.example.com');

        $outsider = Customer::factory()->create(['city' => 'Ankara']);
        $this->api('post', $uri, $fields + ['customer_id' => $outsider->id])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'recipient_not_in_audience');

        $this->api('post', $uri, ['fields' => ['text' => '']])
            ->assertUnprocessable()
            ->assertJsonPath('error.params.errors.0.code', 'empty_field');
    }

    public function test_the_email_preview_is_html_built_from_the_template(): void
    {
        $uri = "/api/campaigns/{$this->campaign->id}/contents/email/preview";

        $this->api('get', $uri)->assertNotFound()->assertJsonPath('error.code', 'content_not_found');

        $this->api('put', "/api/campaigns/{$this->campaign->id}/contents/email", ['fields' => $this->emailContent()])->assertOk();
        $response = $this->actingAs($this->user, 'web')->get("{$uri}?customer_id={$this->shortName->id}")->assertOk();

        $this->assertStringStartsWith('text/html', $response->headers->get('Content-Type'));
        $html = $response->getContent();
        $this->assertStringContainsString('<title>Ece&lt;b&gt;, sepetin seni bekliyor</title>', $html, 'names are escaped');
        $this->assertStringContainsString('href="https://shop.example.com"', $html);
        $this->assertStringContainsString('Sepete git', $html);
        $this->assertStringContainsString('Örnek Mağaza', $html);
    }

    public function test_the_link_target_can_be_changed(): void
    {
        $uri = "/api/campaigns/{$this->campaign->id}/link";

        $this->api('put', $uri, ['type' => 'category', 'category' => 'electronics'])
            ->assertOk()
            ->assertJsonPath('data.link', ['type' => 'category', 'category' => 'electronics', 'url' => null]);

        $this->api('put', $uri, ['type' => 'category'])->assertUnprocessable()->assertJsonValidationErrors(['category']);
        $this->api('put', $uri, ['type' => 'sometimes'])->assertUnprocessable()->assertJsonValidationErrors(['type']);
        $this->api('put', $uri, ['type' => 'custom', 'url' => 'https://evil.com/kampanya'])
            ->assertUnprocessable()
            ->assertExactJson(['error' => ['code' => 'link_not_allowed', 'params' => ['host' => 'evil.com']]]);

        $this->api('put', $uri, ['type' => 'custom', 'url' => 'https://kampanya.shop.example.com/kis', 'category' => 'beauty'])
            ->assertOk()
            ->assertJsonPath('data.link', ['type' => 'custom', 'category' => null, 'url' => 'https://kampanya.shop.example.com/kis']);

        $this->api('post', "/api/campaigns/{$this->campaign->id}/contents/sms/preview", ['fields' => $this->smsContent('Bak: {{link}}')])
            ->assertJsonPath('data.message.text', 'Bak: https://kampanya.shop.example.com/kis');
    }

    public function test_the_offer_can_be_changed(): void
    {
        $uri = "/api/campaigns/{$this->campaign->id}/offer";

        $this->api('get', "/api/campaigns/{$this->campaign->id}")
            ->assertJsonPath('data.offer', ['type' => 'none', 'percent' => null, 'buy' => null, 'pay' => null]);

        $this->api('put', $uri, ['type' => 'percent', 'percent' => 15, 'buy' => 3])
            ->assertOk()
            ->assertJsonPath('data.offer', ['type' => 'percent', 'percent' => 15, 'buy' => null, 'pay' => null]);

        $this->api('put', $uri, ['type' => 'buy_x_pay_y', 'buy' => 3, 'pay' => 2])
            ->assertOk()
            ->assertJsonPath('data.offer', ['type' => 'buy_x_pay_y', 'percent' => null, 'buy' => 3, 'pay' => 2]);

        $this->api('put', $uri, ['type' => 'percent', 'percent' => 95])->assertUnprocessable()->assertJsonValidationErrors(['percent']);
        $this->api('put', $uri, ['type' => 'buy_x_pay_y', 'buy' => 2, 'pay' => 2])->assertUnprocessable()->assertJsonValidationErrors(['pay']);
        $this->api('put', $uri, ['type' => 'free_shipping'])->assertUnprocessable()->assertJsonValidationErrors(['type']);

        $this->api('put', $uri, ['type' => 'none'])
            ->assertOk()
            ->assertJsonPath('data.offer', ['type' => 'none', 'percent' => null, 'buy' => null, 'pay' => null]);
    }

    public function test_the_catalog_lists_placeholders_and_link_types(): void
    {
        $this->api('get', '/api/catalog')
            ->assertJsonPath('data.variables', [
                'sms' => ['first_name', 'last_name', 'city', 'link'],
                'email' => ['first_name', 'last_name', 'city'],
            ])
            ->assertJsonPath('data.link_types', ['product', 'cart', 'category', 'home', 'custom'])
            ->assertJsonPath('data.sending', ['timezone' => 'Europe/Istanbul', 'quiet_start' => '22:00', 'quiet_end' => '09:00', 'rate_per_second' => 100]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function api(string $method, string $uri, array $data = []): TestResponse
    {
        return $this->actingAs($this->user, 'web')->json($method, $uri, $data, $this->spaHeaders());
    }

    /**
     * The Server-Sent Events of a streamed response, with their JSON data decoded.
     *
     * @return list<array{event: string, data: mixed}>
     */
    private function events(TestResponse $response): array
    {
        $events = [];

        foreach (array_filter(explode("\n\n", $response->streamedContent())) as $block) {
            $event = null;
            $data = '';

            foreach (explode("\n", $block) as $line) {
                if (str_starts_with($line, 'event: ')) {
                    $event = substr($line, 7);
                } elseif (str_starts_with($line, 'data: ')) {
                    $data .= substr($line, 6);
                }
            }

            $events[] = ['event' => $event, 'data' => json_decode($data, true)];
        }

        return $events;
    }
}
