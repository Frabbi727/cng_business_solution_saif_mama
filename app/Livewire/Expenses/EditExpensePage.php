<?php

namespace App\Livewire\Expenses;

use App\Actions\Expenses\CorrectExpense;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\HasExpenseForm;
use App\Models\Expense;
use App\Models\ExpensePayment;
use App\Services\ExpenseCalculator;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

class EditExpensePage extends Component
{
    use EditsDocument, HasExpenseForm;

    public function mount(Expense $expense): void
    {
        $this->open($expense->id);
    }

    protected function document(): Expense
    {
        return Expense::query()->with(['category', 'staff', 'payments.paymentLines.moneyAccount', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function correction(): string
    {
        return CorrectExpense::class;
    }

    /**
     * @param  Expense  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        return [
            'expense_category_id' => (string) $document->expense_category_id, 'division' => $document->division->value, 'period' => $document->period->format('Y-m'), 'amount' => $document->amount,
            'staff_id' => (string) $document->staff_id, 'advance_used' => Money::isZero($document->advance_used) ? '' : $document->advance_used, 'note' => (string) $document->note,
        ];
    }

    public function render(ExpenseCalculator $calculator): View
    {
        $expense = $this->document();
        $payments = $expense->payments->reject(fn (ExpensePayment $payment): bool => $payment->isCancelled());

        return view('livewire.expenses.edit-expense-page', [
            ...$this->expenseOptions($expense),
            'expense' => $expense,
            'payments' => $payments,
            'due' => $calculator->due($expense),
            'linked' => $payments->map(fn (ExpensePayment $payment): string => implode(', ', [$payment->entryTitle(), $payment->date->format('d/m/Y'), Money::format($payment->amount)]))->values()->all(),
        ])->title($expense->entryTitle())->layoutData(['back' => route('expenses.list')]);
    }
}
