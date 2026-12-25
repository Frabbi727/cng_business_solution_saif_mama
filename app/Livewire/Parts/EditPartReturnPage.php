<?php

namespace App\Livewire\Parts;

use App\Actions\Parts\CorrectPartReturn;
use App\Actions\Parts\ReturnParts;
use App\Enums\PaymentPurpose;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\HasPartReturnForm;
use App\Models\PartReturn;
use App\Models\PartReturnItem;
use App\Models\PartSale;
use App\Models\PartSaleItem;
use App\Support\Quantity;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

class EditPartReturnPage extends Component
{
    use EditsDocument, HasPartReturnForm;

    public function mount(PartReturn $partReturn): void
    {
        $this->open($partReturn->id);
    }

    protected function document(): PartReturn
    {
        return PartReturn::query()->with(['partSale.customer', 'partSale.items.part.unit', 'items', 'paymentLines', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function returnedSale(): ?PartSale
    {
        return $this->document()->partSale;
    }

    protected function existingReturn(): PartReturn
    {
        return $this->document();
    }

    protected function correction(): string
    {
        return CorrectPartReturn::class;
    }

    /**
     * What came back first, then the rest of the bill, so a forgotten product can be added.
     *
     * @param  PartReturn  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        $returned = $document->partSale === null ? [] : app(ReturnParts::class)->returnedQty($document->partSale, $document);
        $rest = $document->partSale?->items->whereNotIn('part_id', $document->items->pluck('part_id'))
            ->filter(fn (PartSaleItem $item): bool => bccomp($item->qty, $returned[$item->part_id] ?? '0', 3) > 0)
            ->map(fn (PartSaleItem $item): array => $this->newItem($item->part))->values()->all() ?? [];

        return [
            'date' => $document->date->toDateString(),
            'items' => [...$document->items->map(fn (PartReturnItem $item): array => [
                'part_id' => (string) $item->part_id, 'qty' => Quantity::format($item->qty), 'value' => $item->value, 'back_to_stock' => $item->back_to_stock ? '1' : '0',
            ])->all(), ...$rest],
            'lines' => $this->typedLines($document->linesFor(PaymentPurpose::Refund)),
            'note' => (string) $document->note,
        ];
    }

    public function render(): View
    {
        $return = $this->document();

        return view('livewire.parts.edit-part-return-page', [
            ...$this->partReturnOptions(), 'return' => $return, 'accounts' => $this->moneyAccounts($return->paymentLines->pluck('money_account_id')),
        ])->title($return->entryTitle())->layoutData(['back' => $return->partSale ? route('parts.sales.show', $return->partSale) : route('parts.returns')]);
    }
}
