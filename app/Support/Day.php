<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class Day
{
    /**
     * Read a day sent by a date field, such as 2026-12-25. Null when there is no such day, or when the year is a typing mistake.
     */
    public static function parse(string $day): ?CarbonImmutable
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $day, $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) || (int) $parts[1] < 2000) {
            return null;
        }

        return CarbonImmutable::parse($day);
    }
}
