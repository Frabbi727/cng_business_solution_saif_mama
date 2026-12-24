<?php

namespace App\Support;

/**
 * Chassis and engine numbers, compared without capitals, spaces and dashes.
 */
class VehicleNumber
{
    public static function key(string $number): string
    {
        return mb_strtoupper(preg_replace('/[\s\p{Pd}]/u', '', Digits::western($number)));
    }
}
