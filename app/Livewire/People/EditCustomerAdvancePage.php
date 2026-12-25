<?php

namespace App\Livewire\People;

use App\Actions\Customers\CorrectCustomerAdvance;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\HasPaymentLines;
use App\Models\CustomerAdvance;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

class EditCustomerAdvancePage extends Component
{
    use EditsDocument, HasPaymentLines;

    public function mount(CustomerAdvance $customerAdvance): void
    {
        $this->open($customerAdvance->id);
    }

    protected function lineFields(): array
    {
        return ['lines'];
    }

    protected function document(): CustomerAdvance
    {
        return CustomerAdvance::query()->with(['customer', 'paymentLines', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function correction(): string
    {
        return CorrectCustomerAdvance::class;
    }

    /**
     * @param  CustomerAdvance  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        return ['amount' => $document->amount, 'date' => $document->date->toDateString(), 'note' => (string) $document->note, 'lines' => $this->typedLines($document->paymentLines)];
    }

    public function render(): View
    {
        $advance = $this->document();

        return view('livewire.people.edit-customer-advance-page', [
            'advance' => $advance, 'accounts' => $this->moneyAccounts($advance->paymentLines->pluck('money_account_id')),
        ])->title($advance->entryTitle())->layoutData(['back' => route('people.customers.show', $advance->customer)]);
    }
}
