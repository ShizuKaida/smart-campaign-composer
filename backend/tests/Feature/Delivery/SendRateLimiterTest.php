<?php

namespace Tests\Feature\Delivery;

use App\Domain\Delivery\SendRateLimiter;
use App\Enums\Channel;
use Tests\TestCase;

/**
 * The limiter against the real Redis (D-84). Test keys carry their own prefix, apart from a running stack's.
 */
class SendRateLimiterTest extends TestCase
{
    private SendRateLimiter $limiter;

    protected function setUp(): void
    {
        parent::setUp();

        config(['delivery.rate_per_second' => 20]);
        $this->limiter = $this->app->make(SendRateLimiter::class);
        $this->limiter->reset(Channel::Sms);
        $this->limiter->reset(Channel::Email);
    }

    public function test_sends_are_spaced_by_one_interval(): void
    {
        $this->assertSame(0.0, $this->limiter->acquire(Channel::Sms));

        $wait = $this->limiter->acquire(Channel::Sms);

        $this->assertGreaterThan(0.0, $wait);
        $this->assertLessThanOrEqual(0.05, $wait, 'at 20 per second the next slot is at most 50 ms away');
        $this->assertSame(0.0, $this->limiter->acquire(Channel::Email), 'each channel has its own limit');
    }

    public function test_no_second_carries_more_than_the_limit(): void
    {
        $taken = [];
        $until = microtime(true) + 1.5;

        while (microtime(true) < $until) {
            $wait = $this->limiter->acquire(Channel::Sms);

            if ($wait === 0.0) {
                $taken[] = microtime(true);
            } else {
                usleep((int) ceil($wait * 1_000_000));
            }
        }

        foreach ($taken as $start) {
            $inWindow = count(array_filter($taken, fn (float $time) => $time >= $start && $time < $start + 1.0));
            $this->assertLessThanOrEqual(20, $inWindow);
        }

        $this->assertGreaterThanOrEqual(25, count($taken), 'the limit is used, not only respected');
    }
}
