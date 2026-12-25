<?php

namespace App\Livewire\Parts;

use App\Actions\Parts\CorrectSupplierReturn;
use App\Enums\PaymentPurpose;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\HasSupplierReturnForm;
use App\Models\SupplierReturn;
use App\Models\SupplierReturnItem;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

class EditSupplierReturnPage extends Component
{
    use EditsDocument, HasSupplierReturnForm;

    public function mount(SupplierReturn $supplierReturn): void
    {
        $this->open($supplierReturn->id);
    }

    protected function document(): SupplierReturn
    {
        return SupplierReturn::query()->with(['supplier', 'items', 'paymentLines', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function correction(): string
    {
        return CorrectSupplierReturn::class;
    }

    /**
     * @param  SupplierReturn  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        return [
            'date' => $document->date->toDateString(),
            'supplier_id' => (string) $document->supplier_id,
            'items' => $document->items->map(fn (SupplierReturnItem $item): array => ['part_id' => (string) $item->part_id, 'qty' => Quantity::format($item->qty), 'value' => $item->value])->all(),
            'refund' => Money::isZero($document->refund) ? '' : $document->refund,
            'lines' => $this->typedLines($document->linesFor(PaymentPurpose::Refund)),
            'note' => (string) $document->note,
        ];
    }

    public function render(): View
    {
        $return = $this->document();

        return view('livewire.parts.edit-supplier-return-page', [
            ...$this->supplierReturnOptions(), 'return' => $return, 'accounts' => $this->moneyAccounts($return->paymentLines->pluck('money_account_id')),
        ])->title($return->entryTitle())->layoutData(['back' => route('parts.supplier-returns')]);
    }
}
