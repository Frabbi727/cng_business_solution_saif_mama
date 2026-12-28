<?php

namespace App\Livewire\Loans;

use App\Actions\Lending\CorrectLending;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\HasLendingForm;
use App\Models\Borrower;
use App\Models\Lending;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

class EditLendingPage extends Component
{
    use EditsDocument, HasLendingForm;

    public function mount(Lending $lending): void
    {
        $this->open($lending->id);
    }

    protected function document(): Lending
    {
        return Lending::query()->with(['borrower', 'paymentLines', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function correction(): string
    {
        return CorrectLending::class;
    }

    /**
     * @param  Lending  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        return [
            'borrower_id' => (string) $document->borrower_id,
            'description' => (string) $document->description,
            'amount' => $document->amount,
            'already_running' => $document->already_running ? '1' : '0',
            'date' => $document->date->toDateString(),
            'return_date' => (string) $document->return_date?->toDateString(),
            'interest_type' => $document->interest_type->value,
            'interest_value' => Money::isZero($document->interest_value) ? '' : $document->interest_value,
            'note' => (string) $document->note,
            'lines' => $document->already_running ? $this->firstLine() : $this->typedLines($document->paymentLines),
        ];
    }

    public function render(): View
    {
        $lending = $this->document();

        return view('livewire.loans.edit-lending-page', [
            ...$this->lendingOptions(), 'lending' => $lending,
            'borrowers' => Borrower::query()->orderBy('name')->pluck('name', 'id')->all(),
            'accounts' => $this->moneyAccounts($lending->paymentLines->pluck('money_account_id')),
        ])->title($lending->entryTitle())->layoutData(['back' => route('loans.lent.borrowers.show', $lending->borrower_id)]);
    }
}
