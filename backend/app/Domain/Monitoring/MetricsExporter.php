<?php

namespace App\Domain\Monitoring;

use App\Enums\Channel;
use App\Enums\DeliveryStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Prometheus\CollectorRegistry;
use Prometheus\MetricFamilySamples;
use Prometheus\RenderTextFormat;
use Prometheus\Storage\InMemory;
use Throwable;

/**
 * The `/metrics` page in the Prometheus text format (D-46, D-85). Two parts:
 * - what happened while sending, counted in Redis by every worker (Metrics);
 * - the current state, read from the database, the queues and the health checks at the moment Prometheus asks.
 *   Counts of rows that only grow, such as LLM calls, are counters; the rest are gauges.
 * A part that cannot be read is left out; `scc_up` tells which.
 */
final class MetricsExporter
{
    private const NS = Metrics::NAMESPACE;

    public function __construct(
        private readonly Metrics $metrics,
        private readonly SystemStatus $status,
    ) {}

    public function render(): string
    {
        $snapshot = new CollectorRegistry(new InMemory, registerDefaultMetrics: false);
        $database = $this->status->database();
        $redis = $this->status->redis();

        $up = $snapshot->registerGauge(self::NS, 'up', 'Whether a part the application depends on answers (1) or not (0).', ['component']);
        $up->set($database ? 1 : 0, ['database']);
        $up->set($redis ? 1 : 0, ['redis']);

        if ($database) {
            $this->deliveries($snapshot);
            $this->campaigns($snapshot);
            $this->llmCalls($snapshot);
        }

        if ($redis) {
            $up->set($this->status->horizon() === 'running' ? 1 : 0, ['horizon']);
            $up->set($this->status->schedulerRunning() ? 1 : 0, ['scheduler']);
            $this->workers($snapshot);
        }

        return (new RenderTextFormat)->render([...$this->events($redis), ...$snapshot->getMetricFamilySamples()]);
    }

    /**
     * @return list<MetricFamilySamples>
     */
    private function events(bool $redis): array
    {
        if (! $redis) {
            return [];
        }

        try {
            return $this->metrics->registry()->getMetricFamilySamples();
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    private function deliveries(CollectorRegistry $snapshot): void
    {
        $byStatus = $snapshot->registerGauge(self::NS, 'deliveries', 'Messages by channel and status.', ['channel', 'status']);

        foreach (Channel::cases() as $channel) {
            foreach (DeliveryStatus::cases() as $status) {
                $byStatus->set(0, [$channel->value, $status->value]);
            }
        }

        foreach (DB::table('deliveries')->selectRaw('channel, status, count(*) as count')->groupBy('channel', 'status')->get() as $row) {
            $byStatus->set((int) $row->count, [$row->channel, $row->status]);
        }

        // Due but not queued yet: a growing number or age means sending falls behind.
        $now = CarbonImmutable::now();
        $due = $snapshot->registerGauge(self::NS, 'deliveries_due', 'Messages whose send time has come but are not queued yet.', ['channel']);
        $lag = $snapshot->registerGauge(self::NS, 'deliveries_due_lag_seconds', 'How long the oldest due message has been waiting to be queued.', ['channel']);

        $rows = DB::table('deliveries')
            ->whereIn('status', [DeliveryStatus::Scheduled->value, DeliveryStatus::RetryWait->value])
            ->where('next_attempt_at', '<=', $now)
            ->selectRaw('channel, count(*) as count, min(next_attempt_at) as oldest')
            ->groupBy('channel')
            ->get()
            ->keyBy('channel');

        foreach (Channel::cases() as $channel) {
            $row = $rows[$channel->value] ?? null;
            $due->set($row === null ? 0 : (int) $row->count, [$channel->value]);
            $lag->set($row === null ? 0 : max(0, $now->getTimestamp() - CarbonImmutable::parse($row->oldest)->getTimestamp()), [$channel->value]);
        }
    }

    private function campaigns(CollectorRegistry $snapshot): void
    {
        $campaigns = $snapshot->registerGauge(self::NS, 'campaigns', 'Campaigns by status.', ['status']);

        foreach (DB::table('campaigns')->selectRaw('status, count(*) as count')->groupBy('status')->get() as $row) {
            $campaigns->set((int) $row->count, [$row->status]);
        }
    }

    private function llmCalls(CollectorRegistry $snapshot): void
    {
        $calls = $snapshot->registerCounter(self::NS, 'llm_calls_total', 'LLM calls by purpose, driver and whether the answer passed validation.', ['purpose', 'driver', 'valid']);
        $tokens = $snapshot->registerCounter(self::NS, 'llm_tokens_total', 'LLM tokens by purpose and direction.', ['purpose', 'direction']);
        $latency = $snapshot->registerCounter(self::NS, 'llm_latency_seconds_total', 'Time spent waiting for the LLM, by purpose.', ['purpose']);

        $rows = DB::table('llm_calls')
            ->selectRaw('purpose, driver, valid, count(*) as count, coalesce(sum(input_tokens), 0) as input, coalesce(sum(output_tokens), 0) as output, sum(latency_ms) as latency_ms')
            ->groupBy('purpose', 'driver', 'valid')
            ->get();

        foreach ($rows as $row) {
            $calls->incBy((int) $row->count, [$row->purpose, $row->driver, $row->valid ? 'true' : 'false']);
            $tokens->incBy((int) $row->input, [$row->purpose, 'input']);
            $tokens->incBy((int) $row->output, [$row->purpose, 'output']);
            $latency->incBy((int) $row->latency_ms / 1000, [$row->purpose]);
        }
    }

    private function workers(CollectorRegistry $snapshot): void
    {
        $jobs = $snapshot->registerGauge(self::NS, 'queue_jobs', 'Jobs waiting in a queue, delayed ones included.', ['queue']);
        $workers = $snapshot->registerGauge(self::NS, 'queue_workers', 'Horizon worker processes per queue.', ['queue']);
        $running = $this->status->workers();

        foreach ([Channel::Sms->value, Channel::Email->value, 'default'] as $queue) {
            $jobs->set($this->safely(fn () => Queue::size($queue)), [$queue]);
            $workers->set($running[$queue] ?? 0, [$queue]);
        }

        $lastRun = $this->status->schedulerLastRun();
        $snapshot->registerGauge(self::NS, 'scheduler_last_run_timestamp_seconds', 'When the dispatcher last ran, as a Unix time.')
            ->set($lastRun?->getTimestamp() ?? 0);
    }

    private function safely(callable $read): int
    {
        try {
            return (int) $read();
        } catch (Throwable) {
            return 0;
        }
    }
}
