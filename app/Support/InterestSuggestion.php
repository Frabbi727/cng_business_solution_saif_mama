<?php

namespace App\Support;

use App\Enums\InterestMode;

/**
 * The interest a kisti sale would get from a rate. What the owner finally saves counts.
 */
class InterestSuggestion
{
    public static function for(InterestMode $mode, string $rate, string $principal, int $months): string
    {
        $yearly = bcmul($principal, $rate, 6);

        return match ($mode) {
            InterestMode::PerYear => bcround(bcdiv(bcmul($yearly, (string) $months, 6), '1200', 6), 2),
            InterestMode::WholeContract => bcround(bcdiv($yearly, '100', 6), 2),
            InterestMode::Manual => '0.00',
        };
    }
}
