<?php

namespace App\Domain\Monitoring;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * When a background process last ran, shared through the cache so every process can see it (D-84). The dispatcher
 * beats every second; health checks and metrics read it.
 */
final class Heartbeat
{
    public const DISPATCHER = 'dispatcher';

    public function beat(string $process): void
    {
        Cache::forever($this->key($process), CarbonImmutable::now()->getTimestamp());
    }

    public function last(string $process): ?CarbonImmutable
    {
        // The Redis cache store keeps numbers as they are and gives them back as strings.
        $timestamp = Cache::get($this->key($process));

        return is_numeric($timestamp) ? CarbonImmutable::createFromTimestamp((int) $timestamp) : null;
    }

    private function key(string $process): string
    {
        return "monitoring:heartbeat:{$process}";
    }
}
