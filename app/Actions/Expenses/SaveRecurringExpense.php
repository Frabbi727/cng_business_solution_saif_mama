<?php

namespace App\Actions\Expenses;

use App\Enums\Division;
use App\Enums\LogAction;
use App\Models\ExpenseCategory;
use App\Models\RecurringExpense;
use App\Models\Staff;
use App\Services\ActivityLogger;
use App\Support\BanglaText;
use App\Support\Choice;
use App\Support\Digits;
use App\Support\Money;
use App\Support\Month;
use App\Support\Typed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SaveRecurringExpense
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * Add a monthly expense, or change the one with this id. Months already entered stay as they are.
     *
     * @param  array<string, mixed>  $data  name, expense_category_id, division, amount, staff_id, day_of_month, starts_on, ends_on
     *
     * @throws ValidationException
     */
    public function handle(array $data, ?int $id = null): RecurringExpense
    {
        Gate::authorize('owner');

        return DB::transaction(function () use ($data, $id): RecurringExpense {
            $recurring = $id === null ? new RecurringExpense : RecurringExpense::query()->lockForUpdate()->findOrFail($id);
            $before = $id === null ? [] : $recurring->logValues();
            $recurring->fill($this->validate($data, $id));

            if ($recurring->isDirty()) {
                $recurring->save();
                $after = $recurring->refresh()->logValues();
                $this->logger->record(
                    $id === null ? LogAction::Created : LogAction::Updated, $recurring, $id === null ? 'log.person.created' : 'log.person.updated',
                    ['name' => $recurring->name], array_diff_assoc($before, $after), array_diff_assoc($after, $before),
                );
            }

            return $recurring;
        });
    }

    /**
     * Only one that was never entered. The others get a last month.
     *
     * @throws ValidationException
     */
    public function delete(int $id): void
    {
        Gate::authorize('owner');

        DB::transaction(function () use ($id): void {
            $recurring = RecurringExpense::query()->lockForUpdate()->findOrFail($id);

            if ($recurring->expenses()->exists()) {
                throw ValidationException::withMessages(['item' => __('expenses.recurring_in_use')]);
            }

            $values = $recurring->logValues();
            $recurring->delete();
            $this->logger->record(LogAction::Deleted, $recurring, 'log.person.deleted', ['name' => $recurring->name], $values);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?int $id = null): array
    {
        $old = $id === null ? null : RecurringExpense::query()->findOrFail($id);
        $typed = fn (string $field): string => Typed::text($data[$field] ?? null);
        $day = Digits::western($typed('day_of_month'));
        $clean = [
            'name' => Str::squish(BanglaText::normalize($typed('name'))),
            'expense_category_id' => Choice::active(ExpenseCategory::query(), $data['expense_category_id'] ?? null, $old?->expense_category_id),
            'division' => Division::tryFrom($typed('division')),
            'amount' => Money::parse($typed('amount')),
            'staff_id' => Choice::active(Staff::query(), $data['staff_id'] ?? null, $old?->staff_id),
            'day_of_month' => preg_match('/^\d{1,2}$/D', $day) === 1 ? (int) $day : 0,
            'starts_on' => Month::parse($typed('starts_on')),
            'ends_on' => Month::parse($typed('ends_on')),
        ];
        $errors = array_filter([
            'name' => $clean['name'] === '' || mb_strlen($clean['name']) > 80 ? __('expenses.write_name') : null,
            'expense_category_id' => $clean['expense_category_id'] === null ? __('expenses.choose_name') : null,
            'division' => $clean['division'] === null ? __('expenses.choose_division') : null,
            'amount' => $clean['amount'] === null ? __('money.wrong_amount') : null,
            'staff_id' => $clean['staff_id'] === null && $typed('staff_id') !== '' ? __('expenses.choose_staff') : null,
            'day_of_month' => $clean['day_of_month'] < 1 || $clean['day_of_month'] > 31 ? __('expenses.wrong_day') : null,
            'starts_on' => $clean['starts_on'] === null ? __('expenses.choose_month') : null,
            'ends_on' => match (true) {
                $clean['ends_on'] === null => $typed('ends_on') === '' ? null : __('expenses.choose_month'),
                $clean['starts_on'] !== null && $clean['ends_on']->lessThan($clean['starts_on']) => __('expenses.ends_before_start'),
                default => null,
            },
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }
}
