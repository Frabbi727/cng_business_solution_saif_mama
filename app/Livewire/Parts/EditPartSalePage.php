<?php

namespace App\Livewire\Parts;

use App\Actions\Parts\CorrectPartSale;
use App\Enums\PaymentPurpose;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\HasPartSaleForm;
use App\Models\BakiEvent;
use App\Models\PartSale;
use App\Models\PartSaleCharge;
use App\Models\PartSaleItem;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

class EditPartSalePage extends Component
{
    use EditsDocument, HasPartSaleForm;

    public function mount(PartSale $partSale): void
    {
        $this->open($partSale->id);
    }

    protected function document(): PartSale
    {
        return PartSale::query()->with(['customer', 'items', 'charges', 'paymentLines', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function correction(): string
    {
        return CorrectPartSale::class;
    }

    /**
     * @param  PartSale  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        $discount = fn (PartSale|PartSaleItem $row): array => ['discount_type' => $row->discount_type->value ?? '', 'discount_value' => $row->discount_type === null ? '' : $row->discount_value];

        return [
            'date' => $document->date->toDateString(),
            'customer_id' => (string) $document->customer_id,
            'items' => $document->items->map(fn (PartSaleItem $item): array => [
                'part_id' => (string) $item->part_id, 'qty' => Quantity::format($item->qty), 'unit_price' => $item->unit_price, ...$discount($item),
            ])->all(),
            ...$discount($document),
            'charges' => $document->charges->map(fn (PartSaleCharge $charge): array => ['charge_type_id' => (string) $charge->charge_type_id, 'amount' => $charge->amount])->all(),
            'paid_now' => Money::isZero($document->paid_now) ? '' : $document->paid_now,
            'advance_used' => Money::isZero($document->advance_used) ? '' : $document->advance_used,
            'advance_kept' => Money::isZero($document->advance_kept) ? '' : $document->advance_kept,
            'lines' => $this->typedLines($document->linesFor(PaymentPurpose::Payment)),
            'note' => (string) $document->note,
        ];
    }

    public function render(): View
    {
        $sale = $this->document();

        return view('livewire.parts.edit-part-sale-page', [
            ...$this->partSaleOptions($sale),
            'sale' => $sale,
            'accounts' => $this->moneyAccounts($sale->paymentLines->pluck('money_account_id')),
            'linked' => $sale->events()->reject(fn (BakiEvent $event): bool => $event->isCancelled())->map(fn (BakiEvent $event): string => $event->inWords())->all(),
        ])->title($sale->entryTitle())->layoutData(['back' => route('parts.sales.show', $sale)]);
    }
}
