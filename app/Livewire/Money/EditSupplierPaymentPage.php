<?php

namespace App\Livewire\Money;

use App\Actions\Suppliers\CorrectSupplierPayment;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\HasSupplierPaymentForm;
use App\Models\SupplierPayment;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

class EditSupplierPaymentPage extends Component
{
    use EditsDocument, HasSupplierPaymentForm;

    public function mount(SupplierPayment $supplierPayment): void
    {
        $this->open($supplierPayment->id);
    }

    protected function document(): SupplierPayment
    {
        return SupplierPayment::query()->with(['supplier', 'paymentLines', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function correction(): string
    {
        return CorrectSupplierPayment::class;
    }

    /**
     * @param  SupplierPayment  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        return [
            'type' => $document->type->value,
            'supplier_id' => (string) $document->supplier_id,
            'amount' => $document->amount,
            'date' => $document->date->toDateString(),
            'note' => (string) $document->note,
            'lines' => $this->typedLines($document->paymentLines),
        ];
    }

    public function render(): View
    {
        $payment = $this->document();

        return view('livewire.money.edit-supplier-payment-page', [
            ...$this->supplierPaymentOptions(), 'payment' => $payment, 'accounts' => $this->moneyAccounts($payment->paymentLines->pluck('money_account_id')),
        ])->title($payment->entryTitle())->layoutData(['back' => route('people.suppliers.show', $payment->supplier_id)]);
    }
}
