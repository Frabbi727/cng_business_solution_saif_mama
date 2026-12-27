<?php

namespace App\Livewire\Loans;

use App\Actions\Lending\CorrectLendingCollection;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\HasMoneyBackForm;
use App\Models\LendingCollection;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

class EditLendingCollectionPage extends Component
{
    use EditsDocument, HasMoneyBackForm;

    public function mount(LendingCollection $lendingCollection): void
    {
        $this->open($lendingCollection->id);
    }

    protected function document(): LendingCollection
    {
        return LendingCollection::query()->with(['lending.borrower', 'paymentLines', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function correction(): string
    {
        return CorrectLendingCollection::class;
    }

    protected function correctedPayment(): int
    {
        return $this->documentId;
    }

    /**
     * @param  LendingCollection  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        return [
            'lending_id' => (string) $document->lending_id,
            'amount' => $document->amount,
            'principal' => $document->principal,
            'interest' => $document->interest,
            'date' => $document->date->toDateString(),
            'note' => (string) $document->note,
            'lines' => $this->typedLines($document->paymentLines),
        ];
    }

    public function render(): View
    {
        $back = $this->document();

        return view('livewire.loans.edit-lending-collection-page', [
            ...$this->moneyBackOptions(), 'collection' => $back, 'accounts' => $this->moneyAccounts($back->paymentLines->pluck('money_account_id')),
        ])->title($back->entryTitle())->layoutData(['back' => route('loans.lent.borrowers.show', $back->lending->borrower_id)]);
    }
}
