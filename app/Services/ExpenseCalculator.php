<?php

namespace App\Services;

use App\Models\Expense;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place that works out what is still unpaid on an expense.
 */
class ExpenseCalculator
{
    public function due(Expense $expense): string
    {
        return $this->dues([$expense->id])[$expense->id];
    }

    /**
     * A deleted expense owes nothing.
     *
     * @param  list<int>|null  $ids  null for every expense
     * @return array<int, string> by expense id
     */
    public function dues(?array $ids): array
    {
        $payments = DB::table('expense_payments')->whereNull('cancelled_at')->when($ids !== null, fn ($query) => $query->whereIn('expense_id', $ids))
            ->groupBy('expense_id')->selectRaw('expense_id, sum(amount) as amount');

        return DB::table('expenses')->when($ids !== null, fn ($query) => $query->whereIn('expenses.id', $ids))
            ->leftJoinSub($payments, 'payments', 'expense_id', '=', 'expenses.id')
            ->selectRaw('expenses.id, case when cancelled_at is null then expenses.amount - advance_used - coalesce(payments.amount, 0) else 0 end as due')
            ->pluck('due', 'id')->map(fn (mixed $due): string => Money::add((string) $due, '0'))->all();
    }

    /**
     * @return list<int>
     */
    public function unpaidIds(): array
    {
        return array_keys(array_filter($this->dues(null), fn (string $due): bool => ! Money::isZero($due)));
    }

    public function total(): string
    {
        return Money::sum($this->dues(null));
    }

    /**
     * @throws ValidationException when more was paid than the expense is
     */
    public function refuseOverpaid(Expense $expense): void
    {
        $due = $this->due($expense);

        if (Money::compare($due, '0') < 0) {
            throw ValidationException::withMessages(['amount' => __('expenses.overpaid', ['amount' => Money::format(Money::negate($due))])]);
        }
    }
}
