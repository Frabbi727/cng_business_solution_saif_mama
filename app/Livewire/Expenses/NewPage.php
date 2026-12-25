<?php

namespace App\Livewire\Expenses;

use App\Actions\Expenses\RecordExpense;
use App\Enums\Division;
use App\Livewire\Concerns\HasExpenseForm;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\SavesOnce;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\DayCloseService;
use App\Support\Money;
use App\Support\Month;
use App\Support\Typed;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class NewPage extends Component
{
    use HasExpenseForm, OwnerOnly, SavesOnce;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        $this->start();
    }

    private function start(): void
    {
        $this->startRequest();
        $this->form = [
            'expense_category_id' => '', 'division' => Division::Common->value, 'period' => Month::current()->format('Y-m'), 'amount' => '', 'staff_id' => '', ...$this->newPayment(),
        ];
    }

    public function updatedForm(mixed $typed, ?string $key = null): void
    {
        if (in_array($key, ['staff_id', 'amount'], true)) {
            $this->form['advance_used'] = $this->suggestedAdvance($this->chosenStaff(), Typed::text($this->form['amount'] ?? null));
        }
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(RecordExpense::class)->validate($this->form));

        $this->askToConfirm(implode(' ', array_filter([
            $data['payment'] !== null && app(DayCloseService::class)->isClosed($data['payment']['date']) ? __('money.missed_before_count') : null,
            __('expenses.confirm', [
                'name' => ExpenseCategory::query()->whereKey($data['expense_category_id'])->value('name'), 'month' => $data['period']->format('m/Y'),
                'amount' => Money::format($data['amount']), 'paid' => Money::format($data['payment']['amount'] ?? '0'),
            ]),
        ])), 'store', [$this->requestId, $this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $acceptBelowZero = false): void
    {
        $expense = $this->saveOnce(fn (): Expense => app(RecordExpense::class)->handle($requestId, $form, $acceptBelowZero), 'store', [$requestId, $form, true]);

        if ($expense !== null) {
            $this->start();
            $this->notify(__('settings.saved'));
        }
    }

    public function render(): View
    {
        return view('livewire.expenses.new-page', [...$this->expenseOptions(), 'accounts' => $this->moneyAccounts()])->title(__('menu.expenses_new'));
    }
}
