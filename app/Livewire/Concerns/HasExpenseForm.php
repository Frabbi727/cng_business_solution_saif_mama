<?php

namespace App\Livewire\Concerns;

use App\Enums\Division;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Staff;
use App\Services\LedgerService;
use App\Support\Money;
use App\Support\Month;
use App\Support\Typed;
use Illuminate\Database\Eloquent\Builder;

/**
 * The boxes of an expense or salary, for a new one and for correcting one.
 */
trait HasExpenseForm
{
    use HasPaymentLines;

    protected function lineFields(): array
    {
        return ['lines'];
    }

    /**
     * What is paid now, for a new expense.
     *
     * @return array<string, mixed>
     */
    private function newPayment(string $pay = 'all'): array
    {
        return ['date' => today()->toDateString(), 'advance_used' => '', 'pay' => $pay, 'paid_now' => '', 'lines' => $this->firstLine(), 'note' => ''];
    }

    /**
     * The open advance of a member of staff, but not more than the salary.
     */
    private function suggestedAdvance(?int $staffId, string $typedAmount): string
    {
        $open = $staffId === null ? '0.00' : app(LedgerService::class)->staffBalances([$staffId])[$staffId];
        $amount = Money::parse($typedAmount);
        $advance = $amount !== null && Money::compare($open, $amount) > 0 ? $amount : $open;

        return Money::isZero($advance) ? '' : $advance;
    }

    private function chosenStaff(): ?int
    {
        $id = Typed::text($this->form['staff_id'] ?? null);

        return ctype_digit($id) && strlen($id) < 19 ? Staff::query()->whereKey((int) $id)->value('id') : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function expenseOptions(?Expense $existing = null): array
    {
        $offered = fn (Builder $query, ?int $used) => $query->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $used))->orderBy('name')->pluck('name', 'id')->all();

        return [
            'categories' => ['' => __('expenses.choose_name')] + $offered(ExpenseCategory::query(), $existing?->expense_category_id),
            'divisions' => Division::options(),
            'months' => Month::options(12, 0, [$existing?->period]),
            'staff' => ['' => __('common.none')] + $offered(Staff::query(), $existing?->staff_id),
            'toPay' => $this->toPay(),
        ];
    }

    /**
     * The amount less the advance, while typing.
     */
    private function toPay(): string
    {
        $left = Money::sub(Money::parse(Typed::text($this->form['amount'] ?? null)) ?? '0', Money::parse(Typed::text($this->form['advance_used'] ?? null)) ?? '0');

        return str_starts_with($left, '-') ? '0.00' : $left;
    }
}
