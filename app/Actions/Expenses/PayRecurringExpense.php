<?php

namespace App\Actions\Expenses;

use App\Exceptions\BelowZeroException;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Expense;
use App\Models\RecurringExpense;
use App\Support\Month;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Enters a monthly expense for one month, paid or unpaid. Only the amount of that month can differ.
 */
class PayRecurringExpense
{
    public function __construct(private RecordExpense $expenses) {}

    /**
     * @param  string  $period  such as 2026-12
     * @param  array<string, mixed>  $data  amount, advance_used, date, pay, paid_now, lines, note
     *
     * @throws BelowZeroException
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, int $recurringId, string $period, array $data, bool $acceptBelowZero = false): Expense
    {
        Gate::authorize('owner');
        $recurring = RecurringExpense::query()->findOrFail($recurringId);

        return $this->expenses->handle($requestId, $this->withFixed($recurring, $period, $data), $acceptBelowZero, $recurring);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(int $recurringId, string $period, array $data): array
    {
        $recurring = RecurringExpense::query()->findOrFail($recurringId);

        return $this->expenses->validate($this->withFixed($recurring, $period, $data), null, $recurring);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withFixed(RecurringExpense $recurring, string $period, array $data): array
    {
        $month = Month::parse($period);

        if ($month === null || RecurringExpense::query()->whereKey($recurring->id)->inMonth($month)->doesntExist()) {
            throw ValidationException::withMessages(['item' => __('expenses.not_in_month', ['name' => $recurring->name])]);
        }

        return [
            ...$data, 'period' => $period, 'expense_category_id' => (string) $recurring->expense_category_id,
            'division' => $recurring->division->value, 'staff_id' => (string) $recurring->staff_id,
        ];
    }
}
