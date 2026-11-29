<?php

namespace App\Providers;

use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();
    }

    /**
     * Only logged-in users may open the Horizon dashboard, in every environment (D-61).
     *
     * Horizon's default also lets everyone in when APP_ENV=local, which is how compose runs the app.
     */
    protected function authorization(): void
    {
        Horizon::auth(fn ($request) => $request->user() !== null);
    }
}
