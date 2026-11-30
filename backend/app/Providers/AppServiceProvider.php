<?php

namespace App\Providers;

use App\Domain\Delivery\HttpMessageProvider;
use App\Domain\Delivery\MessageProvider;
use App\Domain\Llm\AnthropicLlmClient;
use App\Domain\Llm\Fake\FakeLlmClient;
use App\Domain\Llm\LlmClient;
use App\Domain\Monitoring\Metrics;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Prometheus\CollectorRegistry;
use Prometheus\Storage\Redis as PrometheusRedis;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One fake per application, so a test can queue answers on the instance the code under test uses.
        $this->app->singleton(FakeLlmClient::class);

        $this->app->bind(LlmClient::class, fn ($app) => match (config('llm.driver')) {
            'anthropic' => new AnthropicLlmClient(config('llm.anthropic')),
            default => $app->make(FakeLlmClient::class),
        });

        // The provider sits behind an adapter; pointing PROVIDER_URL at a real one is the only change needed (D-44).
        $this->app->bind(MessageProvider::class, HttpMessageProvider::class);

        // Counters every worker adds to live in Redis, under the application's Redis prefix (D-85). The connection is made
        // on first use, so creating Metrics never fails while Redis is down.
        $this->app->singleton(Metrics::class, fn () => new Metrics(fn () => new CollectorRegistry(
            PrometheusRedis::fromExistingConnection(Redis::connection()->client()),
            registerDefaultMetrics: false,
        )));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // At most 5 login attempts per minute for the same email from the same IP (D-61).
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(Str::lower((string) $request->input('email')).'|'.$request->ip()));
    }
}
