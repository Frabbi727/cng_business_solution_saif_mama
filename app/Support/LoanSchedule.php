<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * The installments a lender asked for, and how a payment is divided over them.
 */
class LoanSchedule
{
    /** How many months can be between two installments. */
    public const array EVERY = [1, 3, 6, 12];

    /**
     * With a rate, each row has the interest of what is left. Without one, the interest is spread evenly. The last row clears the loan.
     *
     * @param  string|null  $amount  of each installment. Null when all is due at once.
     * @param  string|null  $rate  percent a year
     * @param  CarbonImmutable  $from  the day the plan starts
     * @return list<array{number: int, due_date: string, amount: string, principal: string, interest: string}> empty when the installments are too small
     */
    public static function build(string $principal, int $count, ?string $amount, int $every, CarbonImmutable $first, ?string $rate, CarbonImmutable $from): array
    {
        if ($count === 1) {
            $interest = match (true) {
                $amount !== null => Money::sub($amount, $principal),
                $rate !== null => self::interestUntil($principal, $rate, $from, $first),
                default => '0.00',
            };

            return Money::compare($interest, '0') < 0 ? [] : [self::row(1, $first, Money::add($principal, '0'), $interest)];
        }

        $total = bcmul((string) $amount, (string) $count, 2);
        $short = Money::sub($principal, $total);

        // The lender rounds each installment, so together they may miss less than a taka for each.
        if ($rate === null && Money::compare($short, (string) $count) >= 0) {
            return [];
        }

        $spread = $rate === null ? Money::split(Money::compare($short, '0') < 0 ? Money::negate($short) : '0.00', $count) : [];
        $left = $principal;
        $rows = [];

        for ($index = 0; $index < $count && ! Money::isZero($left); $index++) {
            $interest = $rate === null ? $spread[$index] : self::interest($left, $rate, $every);
            $part = Money::sub((string) $amount, $interest);

            if (Money::compare($part, '0') <= 0) {
                return [];
            }

            $part = $index === $count - 1 || Money::compare($part, $left) > 0 ? $left : $part;
            $left = Money::sub($left, $part);
            $rows[] = self::row($index + 1, $first->addMonthsNoOverflow($index * $every), $part, $interest);
        }

        return $rows;
    }

    /**
     * How a payment on this day is divided when the lender did not say. In each open row the interest comes first.
     * Beyond the next row to come there is no interest yet: paying early is paying principal.
     *
     * @param  list<array<string, mixed>>  $rows  with how much of each is covered
     * @return array{principal: string, interest: string}
     */
    public static function suggest(array $rows, string $amount, CarbonImmutable $day, string $owed): array
    {
        $next = collect($rows)->pluck('due_date')->first(fn (string $date): bool => $date > $day->toDateString());
        $left = $amount;
        $interest = '0.00';

        foreach ($rows as $row) {
            $open = Money::sub($row['amount'], $row['covered']);
            $openInterest = Money::sub($row['interest'], $row['covered']);

            if ($next === null || $row['due_date'] <= $next) {
                $interest = Money::add($interest, self::lower(self::above($left), self::above($openInterest)));
            }

            $left = Money::sub($left, self::lower(self::above($left), $open));
        }

        // With more than all that is owed the parts stay below the amount: only the lender knows what the rest is.
        return ['principal' => self::lower(Money::sub($amount, $interest), Money::add($owed, '0')), 'interest' => $interest];
    }

    /**
     * By the month when it is whole months, also from the end of one month to the end of another. Otherwise by the day.
     */
    private static function interestUntil(string $left, string $rate, CarbonImmutable $from, CarbonImmutable $day): string
    {
        $months = (int) round($from->diffInMonths($day));

        return $from->addMonthsNoOverflow($months)->isSameDay($day)
            ? self::interest($left, $rate, $months)
            : Money::share($left, bcmul($rate, (string) (int) round($from->diffInDays($day)), 2), '36500');
    }

    private static function interest(string $left, string $rate, int $months): string
    {
        return Money::share($left, bcmul($rate, (string) $months, 2), '1200');
    }

    /**
     * @return array{number: int, due_date: string, amount: string, principal: string, interest: string}
     */
    private static function row(int $number, CarbonImmutable $due, string $principal, string $interest): array
    {
        return ['number' => $number, 'due_date' => $due->toDateString(), 'amount' => Money::add($principal, $interest), 'principal' => $principal, 'interest' => $interest];
    }

    private static function above(string $amount): string
    {
        return Money::compare($amount, '0') > 0 ? $amount : '0.00';
    }

    private static function lower(string $a, string $b): string
    {
        return Money::compare($a, $b) < 0 ? $a : $b;
    }
}
