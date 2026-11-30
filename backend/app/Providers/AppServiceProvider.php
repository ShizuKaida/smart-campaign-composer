<?php

namespace App\Providers;

use App\Domain\Delivery\HttpMessageProvider;
use App\Domain\Delivery\MessageProvider;
use App\Domain\Llm\AnthropicLlmClient;
use App\Domain\Llm\Fake\FakeLlmClient;
use App\Domain\Llm\LlmClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
