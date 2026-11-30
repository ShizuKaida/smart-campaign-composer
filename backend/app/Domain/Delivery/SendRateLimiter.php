<?php

namespace App\Domain\Delivery;

use App\Enums\Channel;
use Illuminate\Support\Facades\Redis;

/**
 * Spaces each channel's provider calls evenly (D-12, D-84), shared by every worker through Redis. At 50 per second a
 * send may start every 20 ms, so no second ever carries more than the limit and the provider never gets a burst.
 *
 * It is the GCRA ("generic cell rate algorithm"): Redis keeps, per channel, the earliest time the next send may start.
 * Taking a slot moves that time one interval forward; asking too early returns how long to wait. Redis's own clock is
 * used, so the workers' clocks do not matter.
 */
final class SendRateLimiter
{
    private const SCRIPT = <<<'LUA'
        local now = redis.call('TIME')
        local now_us = tonumber(now[1]) * 1000000 + tonumber(now[2])
        local interval = tonumber(ARGV[1])
        local next_us = tonumber(redis.call('GET', KEYS[1]) or '0')
        if next_us > now_us then
            return next_us - now_us
        end
        redis.call('SET', KEYS[1], now_us + interval, 'PX', math.ceil(interval / 1000) + 1000)
        return 0
        LUA;

    /**
     * Takes the next send slot of the channel. Returns 0.0 when it is taken, otherwise the seconds to wait before
     * asking again; nothing is taken in that case.
     */
    public function acquire(Channel $channel): float
    {
        $waitMicroseconds = (int) Redis::connection()->eval(self::SCRIPT, 1, $this->key($channel), $this->intervalMicroseconds());

        return $waitMicroseconds / 1_000_000;
    }

    public function reset(Channel $channel): void
    {
        Redis::connection()->del($this->key($channel));
    }

    private function intervalMicroseconds(): int
    {
        return (int) round(1_000_000 / config('delivery.rate_per_second'));
    }

    private function key(Channel $channel): string
    {
        return "delivery:rate:{$channel->value}";
    }
}
