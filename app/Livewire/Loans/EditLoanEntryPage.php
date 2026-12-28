<?php

namespace App\Livewire\Loans;

use App\Actions\Loans\CorrectLoanEntry;
use App\Enums\LoanEntryType;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\HasLoanEntryForm;
use App\Models\Loan;
use App\Models\LoanEntry;
use App\Services\LoanCalculator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

class EditLoanEntryPage extends Component
{
    use EditsDocument, HasLoanEntryForm;

    public function mount(LoanEntry $loanEntry): void
    {
        $this->open($loanEntry->id);
        $this->hasTypedSplit = true;
    }

    protected function document(): LoanEntry
    {
        return LoanEntry::query()->with(['loan', 'paymentLines', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function correction(): string
    {
        return CorrectLoanEntry::class;
    }

    protected function loan(): Loan
    {
        return $this->document()->loan;
    }

    protected function entryType(): LoanEntryType
    {
        return $this->document()->type;
    }

    protected function correctedEntry(): int
    {
        return $this->documentId;
    }

    /**
     * @param  LoanEntry  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        return [
            'amount' => $document->amount,
            'principal' => $document->principal,
            'interest' => $document->interest,
            'date' => $document->date->toDateString(),
            'note' => (string) $document->note,
            'lines' => $document->type->movesMoney() ? $this->typedLines($document->paymentLines) : [],
        ];
    }

    public function render(LoanCalculator $calculator): View
    {
        $entry = $this->document();
        $back = $entry->loan->deleted_at === null ? route('loans.taken.show', $entry->loan) : route('loans.taken');

        return view('livewire.loans.edit-loan-entry-page', [
            'entry' => $entry, 'back' => $back, 'interestIsIn' => $calculator->hasInterestInOwed($entry->loan), 'accounts' => $this->moneyAccounts($entry->paymentLines->pluck('money_account_id')),
        ])->title($entry->entryTitle())->layoutData(['back' => $back]);
    }
}
