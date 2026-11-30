<?php

namespace App\Domain\Scheduling;

use App\Models\Campaign;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Hours when nothing is sent, in Turkey time (D-22, D-25), for example 22:00–09:00. The range may cross midnight. Equal
 * start and end mean no quiet hours.
 */
final readonly class QuietHours
{
    private function __construct(
        public string $start,
        public string $end,
        private string $timezone,
    ) {}

    public static function of(string $start, string $end, ?string $timezone = null): self
    {
        foreach ([$start, $end] as $time) {
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
                throw new InvalidArgumentException("Not a HH:MM time: {$time}");
            }
        }

        return new self($start, $end, $timezone ?? (string) config('delivery.timezone'));
    }

    public static function defaults(): self
    {
        return self::of((string) config('delivery.quiet_start'), (string) config('delivery.quiet_end'));
    }

    /**
     * The quiet hours a campaign was approved with. Every send of the campaign respects them, retries included (D-84).
     */
    public static function forCampaign(Campaign $campaign): self
    {
        return $campaign->quiet_start === null || $campaign->quiet_end === null
            ? self::defaults()
            : self::of($campaign->quiet_start, $campaign->quiet_end);
    }

    public function contains(CarbonImmutable $moment): bool
    {
        if ($this->start === $this->end) {
            return false;
        }

        $time = $moment->setTimezone($this->timezone)->format('H:i');

        return $this->start < $this->end
            ? $time >= $this->start && $time < $this->end
            : $time >= $this->start || $time < $this->end;
    }

    /**
     * The moment itself when it is allowed, otherwise the end of the quiet hours it falls into.
     */
    public function firstMomentOutside(CarbonImmutable $moment): CarbonImmutable
    {
        if (! $this->contains($moment)) {
            return $moment;
        }

        [$hour, $minute] = array_map('intval', explode(':', $this->end));
        $local = $moment->setTimezone($this->timezone);
        $end = $local->setTime($hour, $minute);

        if ($end->lessThanOrEqualTo($local)) {
            $end = $end->addDay();
        }

        return $end->setTimezone($moment->getTimezone());
    }
}
