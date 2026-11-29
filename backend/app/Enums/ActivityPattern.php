<?php

namespace App\Enums;

/**
 * When a customer mostly uses their phone (D-25). Hours are Turkey time.
 */
enum ActivityPattern: string
{
    case Morning = 'morning';
    case Midday = 'midday';
    case Evening = 'evening';
    case NightOwl = 'night_owl';

    /**
     * @return list<int>
     */
    public function peakHours(): array
    {
        return match ($this) {
            self::Morning => [7, 8, 9, 10],
            self::Midday => [11, 12, 13, 14],
            self::Evening => [18, 19, 20, 21],
            self::NightOwl => [22, 23, 0, 1],
        };
    }
}
