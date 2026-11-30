<?php

namespace Tests\Feature\Scheduling;

use App\Domain\Scheduling\QuietHours;
use App\Domain\Scheduling\SendPlanner;
use App\Enums\SendMode;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class SendPlannerTest extends TestCase
{
    public function test_quiet_hours_cross_midnight_in_turkey_time(): void
    {
        $quiet = QuietHours::of('22:00', '09:00');

        $this->assertFalse($quiet->contains($this->istanbul('2026-12-01 21:59')));
        $this->assertTrue($quiet->contains($this->istanbul('2026-12-01 22:00')));
        $this->assertTrue($quiet->contains($this->istanbul('2026-12-02 03:00')));
        $this->assertFalse($quiet->contains($this->istanbul('2026-12-02 09:00')));
        $this->assertFalse(QuietHours::of('00:00', '00:00')->contains($this->istanbul('2026-12-02 03:00')), 'equal times mean no quiet hours');
        $this->assertTrue(QuietHours::of('12:00', '14:00')->contains($this->istanbul('2026-12-02 13:00')));
    }

    public function test_a_start_in_quiet_hours_moves_to_their_end(): void
    {
        $quiet = QuietHours::of('22:00', '09:00');

        $this->assertEquals($this->istanbul('2026-12-02 09:00'), $quiet->firstMomentOutside($this->istanbul('2026-12-01 23:30')));
        $this->assertEquals($this->istanbul('2026-12-02 09:00'), $quiet->firstMomentOutside($this->istanbul('2026-12-02 03:00')));
        $this->assertEquals($this->istanbul('2026-12-01 21:00'), $quiet->firstMomentOutside($this->istanbul('2026-12-01 21:00')));
    }

    public function test_the_plan_starts_now_or_at_the_chosen_time_outside_quiet_hours(): void
    {
        $planner = new SendPlanner;
        $quiet = QuietHours::of('22:00', '09:00');
        $now = $this->istanbul('2026-12-01 23:30');

        $immediate = $planner->plan(SendMode::Immediate, null, $quiet, $now);
        $this->assertEquals($this->istanbul('2026-12-02 09:00'), $immediate->sendAt);
        $this->assertTrue($immediate->shiftedByQuietHours);

        $scheduled = $planner->plan(SendMode::Scheduled, $this->istanbul('2026-12-02 14:00'), $quiet, $now);
        $this->assertEquals($this->istanbul('2026-12-02 14:00'), $scheduled->sendAt);
        $this->assertFalse($scheduled->shiftedByQuietHours);

        $past = $planner->plan(SendMode::Scheduled, $this->istanbul('2026-12-01 10:00'), QuietHours::of('00:00', '00:00'), $now);
        $this->assertEquals($now, $past->sendAt, 'a time in the past starts now');
    }

    private function istanbul(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($time, 'Europe/Istanbul')->utc();
    }
}
