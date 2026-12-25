<?php

namespace App\Livewire\Expenses;

use App\Actions\Expenses\PayExpense;
use App\Livewire\Concerns\HasPaymentLines;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\SavesOnce;
use App\Models\Expense;
use App\Models\ExpensePayment;
use App\Services\DayCloseService;
use App\Services\ExpenseCalculator;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class UnpaidPage extends Component
{
    use HasPaymentLines, OwnerOnly, SavesOnce, WithPagination;

    /** The bill being paid. */
    #[Locked]
    public ?int $expenseId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    protected function lineFields(): array
    {
        return ['lines'];
    }

    public function start(int $id): void
    {
        $this->stop();
        $this->startRequest();
        $this->expenseId = $id;
        $this->form = ['amount' => app(ExpenseCalculator::class)->due(Expense::query()->findOrFail($id)), 'date' => today()->toDateString(), 'lines' => $this->firstLine(), 'note' => ''];
    }

    public function stop(): void
    {
        $this->cancelConfirmation();
        $this->resetErrorBag();
        $this->reset('expenseId', 'form');
    }

    public function save(): void
    {
        $expense = Expense::query()->with('category')->findOrFail($this->expenseId);
        $data = $this->withFormErrors(fn (): array => app(PayExpense::class)->validate($this->form, $expense));

        $this->askToConfirm(implode(' ', array_filter([
            app(DayCloseService::class)->isClosed($data['date']) ? __('money.missed_before_count') : null,
            __('expenses.confirm_pay', ['name' => $expense->entryTitle(), 'month' => $expense->period->format('m/Y'), 'amount' => Money::format($data['amount'])]),
        ])), 'store', [$this->requestId, $expense->id, $this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, int $expenseId, array $form, bool $acceptBelowZero = false): void
    {
        $payment = $this->saveOnce(fn (): ExpensePayment => app(PayExpense::class)->handle($requestId, $expenseId, $form, $acceptBelowZero), 'store', [$requestId, $expenseId, $form, true]);

        if ($payment !== null) {
            $this->stop();
            $this->notify(__('settings.saved'));
        }
    }

    public function render(ExpenseCalculator $calculator): View
    {
        $expenses = Expense::query()->whereKey($calculator->unpaidIds())->with(['category', 'staff'])->orderBy('date')->orderBy('id')->paginate(25);

        return view('livewire.expenses.unpaid-page', [
            'expenses' => $expenses,
            'paying' => $this->expenseId === null ? null : Expense::query()->with('category')->find($this->expenseId),
            'dues' => $calculator->dues($expenses->modelKeys()),
            'total' => $calculator->total(),
            'accounts' => $this->moneyAccounts(),
        ])->title(__('menu.expenses_unpaid'));
    }
}
