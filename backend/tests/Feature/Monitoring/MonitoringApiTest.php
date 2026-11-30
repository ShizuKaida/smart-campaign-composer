<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Campaign\CampaignApproval;
use App\Domain\Delivery\Dispatcher;
use App\Domain\Delivery\SendRateLimiter;
use App\Domain\Monitoring\Metrics;
use App\Domain\Scheduling\QuietHours;
use App\Enums\Channel;
use App\Enums\SendMode;
use App\MockProvider\Outcome;
use App\MockProvider\Scenarios;
use App\Models\Customer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsReadyCampaigns;
use Tests\Concerns\MakesSpaRequests;
use Tests\Concerns\RoutesHttpToMockProvider;
use Tests\TestCase;

/**
 * Health, metrics and dashboard data (D-46, D-61, D-85). Metrics are counted in the test's own Redis prefix.
 */
class MonitoringApiTest extends TestCase
{
    use BuildsReadyCampaigns, MakesSpaRequests, RefreshDatabase, RoutesHttpToMockProvider;

    protected array $connectionsToTransact = [null, 'provider'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00', 'Europe/Istanbul'));
        $this->routeHttpToMockProvider();
        $this->app->make(Metrics::class)->registry()->wipeStorage();
        $this->app->make(SendRateLimiter::class)->reset(Channel::Sms);
        $this->app->make(SendRateLimiter::class)->reset(Channel::Email);
    }

    public function test_readiness_needs_the_database_and_redis_and_reports_the_scheduler(): void
    {
        $this->getJson('/health/ready')
            ->assertOk()
            ->assertJsonPath('status', 'ready')
            ->assertJsonPath('checks.database', 'ok')
            ->assertJsonPath('checks.redis', 'ok')
            ->assertJsonPath('checks.scheduler.running', false);

        $this->app->make(Dispatcher::class)->tick();

        $this->getJson('/health/ready')
            ->assertJsonPath('checks.scheduler.running', true)
            ->assertJsonPath('checks.scheduler.last_run_at', now()->toIso8601String());

        $this->travel(11)->seconds();
        $this->getJson('/health/ready')->assertOk()->assertJsonPath('checks.scheduler.running', false);
    }

    public function test_a_heartbeat_the_cache_gives_back_as_text_is_read(): void
    {
        // The Redis cache store returns numbers as strings; the test suite's array store would hide that.
        Cache::forever('monitoring:heartbeat:dispatcher', (string) now()->getTimestamp());

        $this->getJson('/health/ready')->assertJsonPath('checks.scheduler.running', true);
    }

    public function test_without_redis_the_application_is_not_ready(): void
    {
        $this->makeRedisUnavailable();

        $this->getJson('/health/ready')
            ->assertStatus(503)
            ->assertJsonPath('status', 'not_ready')
            ->assertJsonPath('checks.database', 'ok')
            ->assertJsonPath('checks.redis', 'failed')
            ->assertJsonPath('checks.horizon', 'unknown');
    }

    public function test_without_redis_metrics_still_answer_and_check_the_token_first(): void
    {
        $this->makeRedisUnavailable();

        $this->get('/metrics', ['Authorization' => 'Bearer wrong'])->assertUnauthorized();

        $body = $this->get('/metrics', ['Authorization' => 'Bearer test-metrics-token'])->assertOk()->getContent();
        $this->assertStringContainsString('scc_up{component="redis"} 0', $body);
        $this->assertStringContainsString('scc_up{component="database"} 1', $body);
        $this->assertStringContainsString('scc_deliveries{channel="sms",status="sent"} 0', $body, 'the database part is still there');
    }

    public function test_metrics_need_the_token(): void
    {
        $this->get('/metrics')->assertUnauthorized();
        $this->get('/metrics', ['Authorization' => 'Bearer wrong'])->assertUnauthorized();

        config(['monitoring.metrics_token' => '']);
        $this->get('/metrics', ['Authorization' => 'Bearer '])->assertUnauthorized();
    }

    public function test_metrics_show_sending_in_the_prometheus_format(): void
    {
        Customer::factory()->create(['first_name' => 'Ayşe', 'phone' => '+905551110001', 'city' => 'İstanbul']);
        Customer::factory()->create(['first_name' => 'Can', 'phone' => '+905551110002', 'city' => 'İstanbul']);
        $this->app->make(Scenarios::class)->queue('+905551110002', [Outcome::Unavailable]);
        $this->app->make(CampaignApproval::class)->approve($this->readyCampaign(['sms']), User::factory()->create(), SendMode::Immediate, null, QuietHours::defaults());
        $this->app->make(Dispatcher::class)->tick();
        DB::table('llm_calls')->insert([
            'purpose' => 'segment', 'driver' => 'fake', 'attempt' => 1, 'request' => '{}', 'valid' => true,
            'input_tokens' => 120, 'output_tokens' => 80, 'latency_ms' => 1500, 'created_at' => now(),
        ]);

        $response = $this->get('/metrics', ['Authorization' => 'Bearer test-metrics-token'])->assertOk();

        $this->assertStringStartsWith('text/plain; version=0.0.4', (string) $response->headers->get('Content-Type'));
        $body = $response->getContent();

        foreach ([
            'scc_up{component="database"} 1',
            'scc_up{component="redis"} 1',
            'scc_up{component="scheduler"} 1',
            'scc_deliveries{channel="sms",status="sent"} 1',
            'scc_deliveries{channel="sms",status="retry_wait"} 1',
            'scc_deliveries{channel="email",status="sent"} 0',
            'scc_deliveries_queued_total{channel="sms"} 2',
            'scc_provider_requests_total{channel="sms",outcome="sent"} 1',
            'scc_provider_requests_total{channel="sms",outcome="not_sent"} 1',
            'scc_provider_request_duration_seconds_count{channel="sms"} 2',
            'scc_campaigns{status="sending"} 1',
            '# TYPE scc_provider_request_duration_seconds histogram',
            '# TYPE scc_llm_calls_total counter',
            'scc_llm_calls_total{purpose="segment",driver="fake",valid="true"} 1',
            'scc_llm_tokens_total{purpose="segment",direction="output"} 80',
            'scc_llm_latency_seconds_total{purpose="segment"} 1.5',
        ] as $line) {
            $this->assertStringContainsString($line, $body);
        }
    }

    public function test_the_dashboard_shows_speed_counts_and_campaigns(): void
    {
        $user = User::factory()->create();
        $this->getJson('/api/dashboard', $this->spaHeaders())->assertUnauthorized();

        Customer::factory()->create(['phone' => '+905551110001', 'city' => 'İstanbul']);
        Customer::factory()->create(['phone' => '+905551110002', 'city' => 'İstanbul']);
        $this->app->make(Scenarios::class)->queue('+905551110002', [Outcome::InvalidRecipient]);
        $campaign = $this->app->make(CampaignApproval::class)->approve($this->readyCampaign(['sms']), $user, SendMode::Immediate, null, QuietHours::defaults());
        $this->app->make(Dispatcher::class)->tick();

        $this->dashboard($user)
            ->assertOk()
            ->assertJsonPath('data.rate_per_second', 100)
            ->assertJsonPath('data.channels.sms.per_second', 0.1)
            ->assertJsonPath('data.channels.sms.statuses.sent', 1)
            ->assertJsonPath('data.channels.sms.statuses.failed', 1)
            ->assertJsonPath('data.system.status', 'ready')
            ->assertJsonPath('data.campaigns.0.id', $campaign->id)
            ->assertJsonPath('data.campaigns.0.status', 'completed')
            ->assertJsonPath('data.campaigns.0.deliveries.channels.sms.sent', 1)
            ->assertJsonPath('data.campaigns.0.not_sent_reasons.invalid_recipient', 1)
            ->assertJsonPath('data.campaigns.0.retryable', 0);

        $this->travel(11)->seconds();
        $this->dashboard($user)->assertJsonPath('data.channels.sms.per_second', 0);
    }

    /**
     * The Redis manager copies its configuration when it is created, so it is created again; Metrics is a singleton
     * that would keep the earlier connection.
     */
    private function makeRedisUnavailable(): void
    {
        config(['database.redis.default.port' => 1]);
        $this->app->forgetInstance('redis');
        $this->app->forgetInstance(Metrics::class);
        Redis::clearResolvedInstance('redis');
    }

    private function dashboard(User $user): TestResponse
    {
        return $this->actingAs($user, 'web')->getJson('/api/dashboard', $this->spaHeaders());
    }
}
