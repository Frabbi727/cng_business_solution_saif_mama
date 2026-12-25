<?php

namespace App\Livewire\Expenses;

use App\Actions\Expenses\SaveRecurringExpense;
use App\Enums\Division;
use App\Livewire\Concerns\HasExpenseForm;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\SavesOnce;
use App\Models\RecurringExpense;
use App\Support\Money;
use App\Support\Month;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Add an expense that comes every month, or change one.
 */
class FixedExpenseFormPage extends Component
{
    use HasExpenseForm, OwnerOnly, SavesOnce;

    #[Locked]
    public ?int $recurringId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(?RecurringExpense $recurringExpense = null): void
    {
        $isNew = ! $recurringExpense?->exists;
        $this->recurringId = $isNew ? null : $recurringExpense->id;
        $this->form = $isNew ? [
            'name' => '', 'expense_category_id' => '', 'division' => Division::Common->value, 'amount' => '', 'staff_id' => '', 'day_of_month' => '1',
            'starts_on' => Month::current()->format('Y-m'), 'ends_on' => '',
        ] : [
            'name' => $recurringExpense->name, 'expense_category_id' => (string) $recurringExpense->expense_category_id, 'division' => $recurringExpense->division->value, 'amount' => $recurringExpense->amount,
            'staff_id' => (string) $recurringExpense->staff_id, 'day_of_month' => (string) $recurringExpense->day_of_month,
            'starts_on' => $recurringExpense->starts_on->format('Y-m'), 'ends_on' => (string) $recurringExpense->ends_on?->format('Y-m'),
        ];
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(SaveRecurringExpense::class)->validate($this->form, $this->recurringId));
        $this->askToConfirm(__($this->recurringId === null ? 'expenses.confirm_add_fixed' : 'people.confirm_change', ['name' => $data['name'], 'amount' => Money::format($data['amount'])]), 'store', [$this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(array $form): void
    {
        $this->withFormErrors(fn (): RecurringExpense => app(SaveRecurringExpense::class)->handle($form, $this->recurringId));
        $this->savedAndOpen('expenses.monthly');
    }

    public function render(): View
    {
        $changing = $this->recurringId === null ? null : RecurringExpense::query()->findOrFail($this->recurringId);

        return view('livewire.expenses.fixed-expense-form-page', [
            ...$this->expenseOptions(),
            'fixedMonths' => Month::options(12, 24, [$changing?->starts_on, $changing?->ends_on]),
        ])->title(__($this->recurringId === null ? 'expenses.add_fixed' : 'expenses.change_fixed'))->layoutData(['back' => route('expenses.monthly')]);
    }
}
