<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

/**
 * The days the summary on Home is about.
 */
enum HomePeriod: string
{
    case Today = 'today';
    case Month = 'month';
    case Year = 'year';

    public function label(): string
    {
        return __('enums.home_period.'.$this->value);
    }

    /**
     * What it is compared with.
     */
    public function beforeLabel(): string
    {
        return __('enums.home_before.'.$this->value);
    }

    /**
     * First and last day, both included.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public function days(): array
    {
        $today = CarbonImmutable::today();

        return [match ($this) {
            self::Today => $today,
            self::Month => $today->startOfMonth(),
            self::Year => $today->startOfYear(),
        }, $today];
    }

    /**
     * The same stretch one day, month or year earlier, so that a month that has just begun is not compared with a whole one.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public function before(): array
    {
        return array_map(fn (CarbonImmutable $day): CarbonImmutable => match ($this) {
            self::Today => $day->subDay(),
            self::Month => $day->subMonthNoOverflow(),
            self::Year => $day->subYearNoOverflow(),
        }, $this->days());
    }
}
