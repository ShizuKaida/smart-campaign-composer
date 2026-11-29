<?php

namespace App\Domain\Segment\Conditions;

use App\Domain\Catalog\Catalog;
use App\Domain\Segment\RuleErrors;
use Carbon\CarbonImmutable;

/**
 * The "last N days" time window shared by event and sequence conditions.
 */
final class Window
{
    public static function check(int $days, string $path, RuleErrors $errors): void
    {
        if ($days < Catalog::MIN_WINDOW_DAYS || $days > Catalog::MAX_WINDOW_DAYS) {
            $errors->add($path, 'window_out_of_range', ['min' => Catalog::MIN_WINDOW_DAYS, 'max' => Catalog::MAX_WINDOW_DAYS]);
        }
    }

    public static function since(int $days): CarbonImmutable
    {
        return CarbonImmutable::now()->subDays($days);
    }
}
