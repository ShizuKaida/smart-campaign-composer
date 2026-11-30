<?php

use App\Domain\Delivery\Dispatcher;
use Illuminate\Support\Facades\Schedule;

// Queues due messages every second (D-15, D-84). The scheduler service runs `schedule:work`, which supports this.
// The overlap lock expires after a minute, so a crashed run cannot stop sending for long.
Schedule::call(fn () => app(Dispatcher::class)->tick())
    ->name('deliveries:dispatch')
    ->everySecond()
    ->withoutOverlapping(1);
