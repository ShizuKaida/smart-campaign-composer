<?php

namespace App\Domain\Scheduling;

use App\Enums\SendMode;
use Carbon\CarbonImmutable;

/**
 * When an approved campaign's messages go out (D-21, D-22, D-25). It only computes times from its inputs, so it is easy
 * to test. With a single send every recipient gets the same time: the first moment at or after the start that is not
 * within quiet hours, in Turkey time. Sending by usage hours (P5) and multiple sends (P1) build on this.
 */
final class SendPlanner
{
    public function plan(SendMode $mode, ?CarbonImmutable $startsAt, QuietHours $quiet, CarbonImmutable $now): SendPlan
    {
        $requested = $mode === SendMode::Scheduled && $startsAt !== null && $startsAt->greaterThan($now) ? $startsAt : $now;
        $sendAt = $quiet->firstMomentOutside($requested);

        return new SendPlan($requested, $sendAt, ! $sendAt->equalTo($requested));
    }
}
