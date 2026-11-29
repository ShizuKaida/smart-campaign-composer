<?php

namespace Tests\Feature\Campaign;

use App\Domain\Llm\Fake\FakeLlmClient;
use App\Domain\Llm\LlmUnavailable;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsSegmentRules;
use Tests\Concerns\MakesSpaRequests;
use Tests\TestCase;

class CampaignApiTest extends TestCase
{
    use BuildsSegmentRules, MakesSpaRequests, RefreshDatabase;

    private const BRIEF = "Son 30 günde sepetine ürün ekleyip alışveriş yapmayan İstanbul'daki kullanıcılara %30 indirim hatırlatması gönder.";

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    public function test_campaign_endpoints_require_login(): void
    {
        $campaign = Campaign::factory()->create();

        $this->postJson('/api/campaigns', ['brief' => self::BRIEF, 'channels' => ['sms']], $this->spaHeaders())->assertUnauthorized();
        $this->getJson("/api/campaigns/{$campaign->id}", $this->spaHeaders())->assertUnauthorized();
        $this->postJson("/api/campaigns/{$campaign->id}/segment/generate", [], $this->spaHeaders())->assertUnauthorized();
        $this->putJson("/api/campaigns/{$campaign->id}/segment", [], $this->spaHeaders())->assertUnauthorized();
    }

    public function test_a_campaign_is_created_as_a_draft_with_its_channels(): void
    {
        $response = $this->api('post', '/api/campaigns', ['brief' => self::BRIEF, 'channels' => ['sms'], 'name' => 'Sepet hatırlatma'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.channels', ['sms'])
            ->assertJsonPath('data.segment', null);

        $this->assertSame($this->user->id, Campaign::query()->findOrFail($response->json('data.id'))->created_by);
    }

    public function test_brief_and_channels_are_validated(): void
    {
        $this->api('post', '/api/campaigns', ['brief' => 'kısa', 'channels' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['brief', 'channels']);

        $this->api('post', '/api/campaigns', ['brief' => self::BRIEF, 'channels' => ['sms', 'push', 'sms']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['channels.0', 'channels.1', 'channels.2']);
    }

    public function test_generating_a_segment_stores_the_rule_and_returns_the_audience(): void
    {
        $campaign = Campaign::factory()->create(['brief' => self::BRIEF]);
        Customer::factory()->create(['city' => 'İstanbul']);

        $this->api('post', "/api/campaigns/{$campaign->id}/segment/generate")
            ->assertOk()
            ->assertJsonPath('data.status', 'audience_ready')
            ->assertJsonPath('data.segment.source', 'llm')
            ->assertJsonPath('data.segment.generated_by', 'fake')
            ->assertJsonPath('data.segment.rule.children.0.value', ['İstanbul'])
            ->assertJsonPath('data.link', ['type' => 'product', 'category' => null, 'url' => null])
            ->assertJsonPath('data.contents', [])
            ->assertJsonStructure(['data' => ['segment' => ['assumptions', 'audience' => ['total', 'sms', 'email']]]]);
    }

    public function test_a_failed_generation_reports_the_problems_and_keeps_the_draft(): void
    {
        $bad = FakeLlmClient::answer($this->segmentAnswer($this->group('all', $this->attribute('gender', 'in', ['female']))));
        $this->app->make(FakeLlmClient::class)->queue($bad, $bad);
        $campaign = Campaign::factory()->create();

        $this->api('post', "/api/campaigns/{$campaign->id}/segment/generate")
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'segment_generation_failed')
            ->assertJsonPath('error.params.errors.0.code', 'unknown_field');

        $this->assertSame('draft', $campaign->refresh()->status->value);
        $this->assertNull($campaign->segment_rule);
    }

    public function test_a_refusal_and_an_unavailable_llm_have_their_own_codes(): void
    {
        $campaign = Campaign::factory()->create();
        $this->app->make(FakeLlmClient::class)->queue(FakeLlmClient::answer('', 'refusal'), new LlmUnavailable('timeout'));

        $this->api('post', "/api/campaigns/{$campaign->id}/segment/generate")
            ->assertUnprocessable()
            ->assertExactJson(['error' => ['code' => 'llm_refused', 'params' => []]]);

        $this->api('post', "/api/campaigns/{$campaign->id}/segment/generate")
            ->assertStatus(503)
            ->assertExactJson(['error' => ['code' => 'llm_unavailable', 'params' => ['reason' => 'timeout']]]);
    }

    public function test_a_manually_edited_rule_is_validated_and_stored(): void
    {
        $campaign = Campaign::factory()->create();

        $this->api('put', "/api/campaigns/{$campaign->id}/segment", ['rule' => $this->group('all', $this->attribute('city', 'in', ['ankara']))])
            ->assertOk()
            ->assertJsonPath('data.status', 'audience_ready')
            ->assertJsonPath('data.segment.source', 'manual')
            ->assertJsonPath('data.segment.rule.children.0.value', ['Ankara']);

        $this->api('put', "/api/campaigns/{$campaign->id}/segment", ['rule' => $this->group('all', $this->attribute('gender', 'in', ['x']))])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_segment_rule');

        $this->api('put', "/api/campaigns/{$campaign->id}/segment", [])
            ->assertUnprocessable()
            ->assertJsonPath('error.params.errors.0.code', 'missing_rule');

        $this->assertSame(['Ankara'], $campaign->refresh()->segment_rule['children'][0]['value']);
    }

    public function test_the_list_is_newest_first_paginated_and_without_audience(): void
    {
        $this->getJson('/api/campaigns', $this->spaHeaders())->assertUnauthorized();

        $older = Campaign::factory()->create(['created_at' => now()->subDay()]);
        $newer = Campaign::factory()->create(['segment_rule' => $this->group('all', $this->attribute('city', 'in', ['Ankara']))]);
        Campaign::factory()->count(20)->create(['created_at' => now()->subDays(2)]);

        $response = $this->api('get', '/api/campaigns')
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonPath('meta.total', 22)
            ->assertJsonPath('meta.per_page', 20);

        $this->assertSame(['id', 'name', 'brief', 'channels', 'status', 'created_at'], array_keys($response->json('data.0')));
    }

    public function test_show_returns_the_campaign_and_unknown_ids_are_not_found(): void
    {
        $campaign = Campaign::factory()->create();

        $this->api('get', "/api/campaigns/{$campaign->id}")->assertOk()->assertJsonPath('data.id', $campaign->id);
        $this->api('get', '/api/campaigns/00000000-0000-0000-0000-000000000000')->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function api(string $method, string $uri, array $data = []): TestResponse
    {
        return $this->actingAs($this->user, 'web')->json($method, $uri, $data, $this->spaHeaders());
    }
}
