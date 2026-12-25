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
     * One more kisti on its own day, such as a late fee.
     *
     * @param  list<array{number: int, due_date: string, amount: string}>  $rows
     * @return list<array{number: int, due_date: string, amount: string}>
     */
    public static function withExtra(array $rows, string $dueDate, string $amount): array
    {
        return collect([...$rows, ['number' => 0, 'due_date' => $dueDate, 'amount' => $amount]])->sortBy('due_date')->values()
            ->map(fn (array $row, int $index): array => [...$row, 'number' => $index + 1])->all();
    }

    /**
     * Put more money on rows that say how much of each is covered, the oldest first, and tell where it went.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{number: int, due_date: string, amount: string, left: string}>
     */
    public static function fill(array &$rows, string $amount): array
    {
        $parts = [];

        foreach ($rows as $index => $row) {
            $left = Money::sub($row['amount'], $row['covered']);

            if (Money::isZero($left) || Money::compare($amount, '0') <= 0) {
                continue;
            }

            $part = Money::compare($amount, $left) < 0 ? $amount : $left;
            $rows[$index]['covered'] = Money::add($row['covered'], $part);
            $amount = Money::sub($amount, $part);
            $parts[] = ['number' => $row['number'], 'due_date' => $row['due_date'], 'amount' => $part, 'left' => Money::sub($left, $part)];
        }

        return $parts;
    }

    /**
     * What is left to pay on the first open kisti together.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function leftOfFirst(array $rows, int $count): string
    {
        return Money::sum(collect($rows)->map(fn (array $row): string => Money::sub($row['amount'], $row['covered']))->reject(Money::isZero(...))->take($count));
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
