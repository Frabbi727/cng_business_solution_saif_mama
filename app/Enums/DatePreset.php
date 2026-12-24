<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

enum DatePreset: string
{
    case Today = 'today';
    case SevenDays = 'seven_days';
    case ThisMonth = 'this_month';
    case LastMonth = 'last_month';
    case ThisYear = 'this_year';
    case All = 'all';
    case Own = 'own';

    public function label(): string
    {
        return __('enums.date_preset.'.$this->value);
    }

    /**
     * First and last day, both included. Null when the user picks the dates.
     *
     * @return array{CarbonImmutable, CarbonImmutable}|null
     */
    public function days(): ?array
    {
        $today = CarbonImmutable::today();

        return match ($this) {
            self::Today => [$today, $today],
            self::SevenDays => [$today->subDays(6), $today],
            self::ThisMonth => [$today->startOfMonth(), $today],
            self::LastMonth => [$today->startOfMonth()->subMonth(), $today->startOfMonth()->subDay()],
            self::ThisYear => [$today->startOfYear(), $today],
            self::All => [CarbonImmutable::create(2000, 1, 1), $today],
            self::Own => null,
        };
    }
}
