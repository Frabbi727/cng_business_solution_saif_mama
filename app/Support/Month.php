<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * A month chosen in a form, such as 2026-12. It is kept as its first day.
 */
class Month
{
    public static function parse(string $month): ?CarbonImmutable
    {
        return Day::parse($month.'-01');
    }

    public static function current(): CarbonImmutable
    {
        return CarbonImmutable::today()->startOfMonth();
    }

    /**
     * Months to choose from, newest first.
     *
     * @param  int  $back  how many months before this one
     * @param  int  $ahead  how many after it
     * @param  list<?CarbonImmutable>  $also  months a saved row already has
     * @return array<string, string>
     */
    public static function options(int $back, int $ahead = 0, array $also = []): array
    {
        return collect(range($ahead, -$back))->map(fn (int $away): CarbonImmutable => self::current()->addMonthsNoOverflow($away))
            ->concat(array_filter($also))->sortDesc()->mapWithKeys(fn (CarbonImmutable $month): array => [$month->format('Y-m') => $month->format('m/Y')])->all();
    }
}
