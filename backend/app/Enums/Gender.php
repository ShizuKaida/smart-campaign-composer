<?php

namespace App\Enums;

/**
 * A customer's gender, as given at sign-up; segment rules can select by it (D-91).
 */
enum Gender: string
{
    case Female = 'female';
    case Male = 'male';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $gender) => $gender->value, self::cases());
    }
}
