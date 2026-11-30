<?php

use App\Domain\Campaign\CampaignBlocked;
use App\Http\ApiError;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// The mock-provider container serves only the provider's routes and the application only its own (D-44, D-83); the test
// suite loads both, so the application and the provider can be tested against each other.
$mockProvider = filter_var(env('MOCK_PROVIDER', false), FILTER_VALIDATE_BOOL);
$testing = env('APP_ENV') === 'testing';

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: $mockProvider && ! $testing ? null : __DIR__.'/../routes/web.php',
        api: $mockProvider && ! $testing ? null : __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/health',
        then: function () use ($mockProvider, $testing) {
            // Readiness and metrics belong to the application; they need no session, so no middleware group (D-85).
            if (! $mockProvider || $testing) {
                Route::group([], __DIR__.'/../routes/monitoring.php');
            }

            if ($mockProvider || $testing) {
                Route::group([], __DIR__.'/../routes/mock-provider.php');
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA mode: requests from the frontend origin are authenticated with the session cookie (D-61).
        $middleware->statefulApi();

        // The login screen is the frontend's, so the backend never redirects a guest; it answers 401 (D-61).
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // User-facing API errors are a code plus parameters; the UI turns them into text (D-56).
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiError::response('unauthenticated', status: 401);
            }
        });

        $exceptions->render(function (CampaignBlocked $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiError::response($e->errorCode, $e->params, $e->status);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiError::response(
                    'too_many_attempts',
                    ['retry_after' => (int) ($e->getHeaders()['Retry-After'] ?? 60)],
                    429,
                    $e->getHeaders(),
                );
            }
        });
    })->create();
