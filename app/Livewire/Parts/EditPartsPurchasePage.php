<?php

namespace App\Livewire\Parts;

use App\Actions\Parts\CorrectPartsPurchase;
use App\Enums\Division;
use App\Enums\PaymentPurpose;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\HasPartsPurchaseForm;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

class EditPartsPurchasePage extends Component
{
    use EditsDocument, HasPartsPurchaseForm;

    public function mount(Purchase $purchase): void
    {
        $this->open($purchase->id);
    }

    protected function document(): Purchase
    {
        return Purchase::query()->where('division', Division::Parts)->with(['supplier', 'paymentLines', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function correction(): string
    {
        return CorrectPartsPurchase::class;
    }

    /**
     * @param  Purchase  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        $paid = $document->paidFor(PaymentPurpose::Payment);

        return [
            'date' => $document->date->toDateString(),
            'supplier_id' => (string) $document->supplier_id,
            'invoice_no' => (string) $document->invoice_no,
            'note' => (string) $document->note,
            'items' => $document->items->map(fn (PurchaseItem $item): array => [
                'part_id' => (string) $item->part_id, 'qty' => Quantity::format($item->qty), 'total' => $item->line_total,
            ])->all(),
            'extra_cost' => Money::isZero($document->extra_cost) ? '' : $document->extra_cost,
            'extra_lines' => $this->typedLines($document->linesFor(PaymentPurpose::ExtraCost)),
            'paid_now' => Money::isZero($paid) ? '' : $paid,
            'paid_lines' => $this->typedLines($document->linesFor(PaymentPurpose::Payment)),
        ];
    }

    public function render(): View
    {
        $purchase = $this->document();

        return view('livewire.parts.edit-parts-purchase-page', [
            ...$this->partsPurchaseOptions(), 'purchase' => $purchase, 'accounts' => $this->moneyAccounts($purchase->paymentLines->pluck('money_account_id')),
        ])->title($purchase->entryTitle())->layoutData(['back' => route('parts.stock')]);
    }
}
