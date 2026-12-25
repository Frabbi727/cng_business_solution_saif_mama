<?php

namespace App\Livewire\Expenses;

use App\Actions\Expenses\CorrectExpensePayment;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\HasPaymentLines;
use App\Models\ExpensePayment;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

class EditExpensePaymentPage extends Component
{
    use EditsDocument, HasPaymentLines;

    public function mount(ExpensePayment $expensePayment): void
    {
        $this->open($expensePayment->id);
    }

    protected function lineFields(): array
    {
        return ['lines'];
    }

    protected function document(): ExpensePayment
    {
        return ExpensePayment::query()->with(['expense.category', 'expense.staff', 'paymentLines', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function correction(): string
    {
        return CorrectExpensePayment::class;
    }

    /**
     * @param  ExpensePayment  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        return ['amount' => $document->amount, 'date' => $document->date->toDateString(), 'note' => (string) $document->note, 'lines' => $this->typedLines($document->paymentLines)];
    }

    public function render(): View
    {
        $payment = $this->document();

        return view('livewire.expenses.edit-expense-payment-page', [
            'payment' => $payment, 'accounts' => $this->moneyAccounts($payment->paymentLines->pluck('money_account_id')),
        ])->title($payment->entryTitle())->layoutData(['back' => route('expenses.edit', $payment->expense)]);
    }
}
