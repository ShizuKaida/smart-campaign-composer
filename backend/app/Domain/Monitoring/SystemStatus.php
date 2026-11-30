<?php

namespace App\Domain\Monitoring;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\SupervisorRepository;
use Throwable;

/**
 * Whether the parts the application depends on are up (D-61, D-85). The database and Redis decide readiness: without
 * them no request can be served. The workers and the scheduler only affect sending, so they are reported, not required.
 */
final class SystemStatus
{
    public function __construct(
        private readonly Heartbeat $heartbeat,
        private readonly MasterSupervisorRepository $masters,
        private readonly SupervisorRepository $supervisors,
    ) {}

    public function ready(): bool
    {
        return $this->database() && $this->redis();
    }

    public function database(): bool
    {
        return $this->succeeds(fn () => DB::select('select 1'));
    }

    public function redis(): bool
    {
        return $this->succeeds(fn () => Redis::connection()->ping());
    }

    /**
     * @return 'running'|'paused'|'inactive'|'unknown'
     */
    public function horizon(): string
    {
        try {
            $masters = $this->masters->all();
        } catch (Throwable) {
            return 'unknown';
        }

        if ($masters === []) {
            return 'inactive';
        }

        return collect($masters)->contains(fn ($master) => $master->status === 'paused') ? 'paused' : 'running';
    }

    /**
     * Running worker processes per queue, e.g. ['sms' => 10, 'email' => 10].
     *
     * @return array<string, int>
     */
    public function workers(): array
    {
        $workers = [];

        try {
            foreach ($this->supervisors->all() as $supervisor) {
                foreach ((array) $supervisor->processes as $queue => $count) {
                    // Horizon names them "connection:queue", e.g. "redis:sms".
                    $name = str_contains((string) $queue, ':') ? substr((string) $queue, strpos((string) $queue, ':') + 1) : (string) $queue;
                    $workers[$name] = ($workers[$name] ?? 0) + (int) $count;
                }
            }
        } catch (Throwable) {
            return [];
        }

        ksort($workers);

        return $workers;
    }

    public function schedulerLastRun(): ?CarbonImmutable
    {
        return $this->heartbeat->last(Heartbeat::DISPATCHER);
    }

    public function schedulerRunning(): bool
    {
        $last = $this->schedulerLastRun();

        return $last !== null && $last->greaterThanOrEqualTo(CarbonImmutable::now()->subSeconds(config('monitoring.scheduler_max_age_seconds')));
    }

    /**
     * @return array{status: string, checks: array<string, mixed>}
     */
    public function report(): array
    {
        $database = $this->database();
        $redis = $this->redis();

        // Horizon and the heartbeat live in Redis; without it they cannot be read.
        return [
            'status' => $database && $redis ? 'ready' : 'not_ready',
            'checks' => [
                'database' => $database ? 'ok' : 'failed',
                'redis' => $redis ? 'ok' : 'failed',
                'horizon' => $redis ? $this->horizon() : 'unknown',
                'workers' => $redis ? $this->workers() : [],
                'scheduler' => [
                    'running' => $redis && $this->schedulerRunning(),
                    'last_run_at' => $redis ? $this->schedulerLastRun()?->toIso8601String() : null,
                ],
            ],
        ];
    }

    private function succeeds(callable $check): bool
    {
        try {
            $check();

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
