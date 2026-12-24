<?php

namespace App\Services;

use App\Models\MoneyAccount;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Finds money accounts that a change pushes below zero at the end of any day.
 */
class MoneyWarnings
{
    /**
     * End-of-day balances of every money account: the balance before the first day under '', then one per day with entries.
     *
     * @return array<int, array<string, string>>
     */
    public function dayEnds(CarbonImmutable $from): array
    {
        $rows = DB::select(<<<'SQL'
            with days as (
                select ma.id, case when e.date < ? then '' else e.date::text end as day, sum(l.debit - l.credit) as change
                from money_accounts ma
                join journal_lines l on l.account_id = ma.account_id
                join journal_entries e on e.id = l.journal_entry_id
                group by 1, 2
            )
            select id, day, (sum(change) over (partition by id order by day collate "C"))::text as balance from days order by id, day collate "C"
        SQL, [$from->toDateString()]);

        $balances = [];

        foreach ($rows as $row) {
            $balances[$row->id][$row->day] = $row->balance;
        }

        return $balances;
    }

    /**
     * Accounts that are below zero on some day, and lower there than before.
     *
     * @param  array<int, array<string, string>>  $before
     * @param  array<int, array<string, string>>  $after
     * @return list<string>
     */
    public function newlyBelowZero(array $before, array $after): array
    {
        $ids = [];

        foreach ($after as $id => $days) {
            $old = $before[$id] ?? [];
            $allDays = array_unique([...array_map(strval(...), array_keys($old)), ...array_map(strval(...), array_keys($days))]);
            sort($allDays, SORT_STRING);
            $oldBalance = $newBalance = '0.00';

            foreach ($allDays as $day) {
                $oldBalance = $old[$day] ?? $oldBalance;
                $newBalance = $days[$day] ?? $newBalance;

                if (Money::compare($newBalance, '0') < 0 && Money::compare($newBalance, $oldBalance) < 0) {
                    $ids[] = $id;
                    break;
                }
            }
        }

        return MoneyAccount::query()->whereKey($ids)->orderBy('id')->pluck('name')->all();
    }
}
