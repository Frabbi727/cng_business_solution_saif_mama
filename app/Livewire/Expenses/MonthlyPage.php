<?php

namespace App\Livewire\Expenses;

use App\Actions\Expenses\PayRecurringExpense;
use App\Actions\Expenses\SaveRecurringExpense;
use App\Enums\Division;
use App\Livewire\Concerns\HasExpenseForm;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\SavesOnce;
use App\Models\Expense;
use App\Models\RecurringExpense;
use App\Services\DayCloseService;
use App\Services\ExpenseCalculator;
use App\Support\Money;
use App\Support\Month;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Rent, salaries and other expenses of every month: enter them for a month, and manage the list.
 */
class MonthlyPage extends Component
{
    use HasExpenseForm, OwnerOnly, SavesOnce;

    #[Url]
    public string $month = '';

    /** The monthly expense being entered. */
    #[Locked]
    public ?int $enteringId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    /** The monthly expense being changed, 0 for a new one. */
    #[Locked]
    public ?int $changingId = null;

    /** @var array<string, mixed> */
    public array $fixed = [];

    public function mount(): void
    {
        $this->month = (Month::parse($this->month) ?? Month::current())->format('Y-m');
    }

    public function updatedMonth(): void
    {
        $this->stop();
    }

    /**
     * @param  string  $pay  "all" for paid, "none" for unpaid
     */
    public function start(int $id, string $pay): void
    {
        $this->stop();
        $recurring = RecurringExpense::query()->findOrFail($id);
        $this->startRequest();
        $this->enteringId = $id;
        $this->form = [
            'amount' => $recurring->amount, 'staff_id' => (string) $recurring->staff_id, ...$this->newPayment($pay === 'none' ? 'none' : 'all'),
            'advance_used' => $this->suggestedAdvance($recurring->staff_id, $recurring->amount),
        ];
    }

    public function stop(): void
    {
        $this->cancelConfirmation();
        $this->resetErrorBag();
        $this->reset('enteringId', 'form', 'changingId', 'fixed');
    }

    public function save(): void
    {
        $recurring = RecurringExpense::query()->findOrFail($this->enteringId);
        $data = $this->withFormErrors(fn (): array => app(PayRecurringExpense::class)->validate($recurring->id, $this->month, $this->form));

        $this->askToConfirm(implode(' ', array_filter([
            $data['payment'] !== null && app(DayCloseService::class)->isClosed($data['payment']['date']) ? __('money.missed_before_count') : null,
            __('expenses.confirm', ['name' => $recurring->name, 'month' => $data['period']->format('m/Y'), 'amount' => Money::format($data['amount']), 'paid' => Money::format($data['payment']['amount'] ?? '0')]),
        ])), 'store', [$this->requestId, $recurring->id, $this->month, $this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, int $recurringId, string $month, array $form, bool $acceptBelowZero = false): void
    {
        $expense = $this->saveOnce(
            fn (): Expense => app(PayRecurringExpense::class)->handle($requestId, $recurringId, $month, $form, $acceptBelowZero),
            'store', [$requestId, $recurringId, $month, $form, true],
        );

        if ($expense !== null) {
            $this->stop();
            $this->notify(__('settings.saved'));
        }
    }

    public function add(): void
    {
        $this->stop();
        $this->changingId = 0;
        $this->fixed = [
            'name' => '', 'expense_category_id' => '', 'division' => Division::Common->value, 'amount' => '', 'staff_id' => '', 'day_of_month' => '1',
            'starts_on' => Month::current()->format('Y-m'), 'ends_on' => '',
        ];
    }

    public function edit(int $id): void
    {
        $this->stop();
        $recurring = RecurringExpense::query()->findOrFail($id);
        $this->changingId = $id;
        $this->fixed = [
            'name' => $recurring->name, 'expense_category_id' => (string) $recurring->expense_category_id, 'division' => $recurring->division->value, 'amount' => $recurring->amount,
            'staff_id' => (string) $recurring->staff_id, 'day_of_month' => (string) $recurring->day_of_month,
            'starts_on' => $recurring->starts_on->format('Y-m'), 'ends_on' => (string) $recurring->ends_on?->format('Y-m'),
        ];
    }

    public function saveFixed(): void
    {
        abort_if($this->changingId === null, 404);
        $data = $this->withFormErrors(fn (): array => app(SaveRecurringExpense::class)->validate($this->fixed, $this->changingId ?: null), 'fixed');
        $this->askToConfirm(__($this->changingId === 0 ? 'expenses.confirm_add_fixed' : 'people.confirm_change', ['name' => $data['name'], 'amount' => Money::format($data['amount'])]), 'storeFixed', [$this->changingId, $this->fixed]);
    }

    /**
     * @param  array<string, mixed>  $fixed
     */
    protected function storeFixed(int $id, array $fixed): void
    {
        $this->withFormErrors(fn (): RecurringExpense => app(SaveRecurringExpense::class)->handle($fixed, $id ?: null), 'fixed');
        $this->stop();
        $this->notify(__('settings.saved'));
    }

    public function askToDelete(int $id): void
    {
        $this->stop();
        $this->askToConfirm(__('people.confirm_delete', ['name' => RecurringExpense::query()->findOrFail($id)->name]), 'delete', [$id]);
    }

    protected function delete(int $id): void
    {
        app(SaveRecurringExpense::class)->delete($id);
        $this->notify(__('settings.saved'));
    }

    public function render(ExpenseCalculator $calculator): View
    {
        $month = Month::parse($this->month) ?? Month::current();
        $changing = $this->changingId ? RecurringExpense::query()->find($this->changingId) : null;
        $entered = Expense::query()->standing()->whereNotNull('recurring_expense_id')->where('period', $month->toDateString())->get()->keyBy('recurring_expense_id');

        return view('livewire.expenses.monthly-page', [
            ...$this->expenseOptions(),
            'chosen' => $month,
            'recurring' => RecurringExpense::query()->inMonth($month)->with('staff')->orderBy('day_of_month')->orderBy('id')->get(),
            'others' => RecurringExpense::query()->whereNotIn('id', RecurringExpense::query()->inMonth($month)->select('id'))->with('staff')->orderBy('name')->get(),
            'entered' => $entered,
            'entering' => $this->enteringId === null ? null : RecurringExpense::query()->find($this->enteringId),
            'dues' => $calculator->dues($entered->pluck('id')->all()),
            'changing' => $changing,
            'fixedMonths' => Month::options(12, 24, [$changing?->starts_on, $changing?->ends_on]),
            'accounts' => $this->moneyAccounts(),
        ])->title(__('menu.expenses_monthly'));
    }
}
