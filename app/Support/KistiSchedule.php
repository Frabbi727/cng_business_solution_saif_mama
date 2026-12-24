<?php

namespace App\Support;

use App\Enums\KistiState;
use Carbon\CarbonImmutable;

/**
 * Divides a baki into monthly kisti, and shows which of them the money received so far covers.
 */
class KistiSchedule
{
    /**
     * @return list<array{number: int, due_date: string, amount: string}>
     */
    public static function build(string $due, int $months, CarbonImmutable $first): array
    {
        return self::respread($due, array_map(
            fn (int $month): string => $first->addMonthsNoOverflow($month)->toDateString(),
            range(0, $months - 1),
        ));
    }

    /**
     * Divide the due over these days in whole taka. The last kisti takes the rest, and no kisti is empty.
     *
     * @param  list<string>  $dates
     * @return list<array{number: int, due_date: string, amount: string}>
     */
    public static function respread(string $due, array $dates): array
    {
        if (Money::compare($due, '0') <= 0) {
            return [];
        }

        $wholeTaka = bcdiv($due, '1', 0);
        // With fewer taka than kisti, use fewer kisti.
        $count = max(1, bccomp($wholeTaka, (string) count($dates)) < 0 ? (int) $wholeTaka : count($dates));
        $share = bcdiv($due, (string) $count, 0);
        $rows = [];

        foreach (array_slice($dates, 0, $count) as $index => $date) {
            $isLast = $index === $count - 1;
            $rows[] = [
                'number' => $index + 1,
                'due_date' => $date,
                'amount' => $isLast ? Money::sub($due, bcmul($share, (string) ($count - 1))) : Money::add($share, '0'),
            ];
        }

        return $rows;
    }

    /**
     * Money covers the oldest kisti first.
     *
     * @param  list<array{number: int, due_date: string, amount: string}>  $rows
     * @return list<array{number: int, due_date: string, amount: string, covered: string, state: KistiState}>
     */
    public static function cover(array $rows, string $credits, CarbonImmutable $today): array
    {
        $left = $credits;

        return array_map(function (array $row) use (&$left, $today): array {
            $covered = Money::compare($left, $row['amount']) >= 0 ? $row['amount'] : (Money::compare($left, '0') > 0 ? Money::add($left, '0') : '0.00');
            $left = Money::sub($left, $covered);
            $state = match (true) {
                Money::compare($covered, $row['amount']) === 0 => KistiState::Paid,
                $row['due_date'] < $today->toDateString() => KistiState::Overdue,
                Money::isZero($covered) => KistiState::Due,
                default => KistiState::Part,
            };

            return [...$row, 'covered' => $covered, 'state' => $state];
        }, $rows);
    }
}
