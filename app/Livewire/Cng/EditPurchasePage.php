<?php

namespace App\Livewire\Cng;

use App\Actions\Cng\CorrectPurchase;
use App\Enums\Division;
use App\Enums\PaymentPurpose;
use App\Enums\UnitStatus;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\HasPurchaseForm;
use App\Models\CngUnit;
use App\Models\Purchase;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

class EditPurchasePage extends Component
{
    use EditsDocument, HasPurchaseForm;

    public function mount(Purchase $purchase): void
    {
        $this->open($purchase->id);
    }

    protected function document(): Purchase
    {
        return Purchase::query()->where('division', Division::Cng)->with(['supplier', 'paymentLines', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function correction(): string
    {
        return CorrectPurchase::class;
    }

    /**
     * @param  Purchase  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        $units = $document->units()->when(! $document->isCancelled(), fn ($query) => $query->where('status', '<>', UnitStatus::Cancelled))->orderBy('id')->get();
        // Equal shares stay empty in the form, so they follow a new extra cost.
        $isShared = $units->pluck('extra_share')->all() === Money::split($document->extra_cost, $units->count());
        $paid = $document->paidFor(PaymentPurpose::Payment);

        return [
            'date' => $document->date->toDateString(),
            'supplier_id' => (string) $document->supplier_id,
            'invoice_no' => (string) $document->invoice_no,
            'note' => (string) $document->note,
            'units' => $units->map(fn (CngUnit $unit): array => [
                'id' => (string) $unit->id, 'brand_id' => (string) $unit->brand_id, 'model_id' => (string) $unit->model_id, 'color_id' => (string) $unit->color_id,
                'chassis_no' => $unit->chassis_no, 'engine_no' => $unit->engine_no, 'price' => $unit->purchase_price, 'extra_share' => $isShared ? '' : $unit->extra_share,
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

        return view('livewire.cng.edit-purchase-page', [
            ...$this->purchaseOptions(), 'purchase' => $purchase, 'accounts' => $this->moneyAccounts($purchase->paymentLines->pluck('money_account_id')),
        ])->title($purchase->entryTitle())->layoutData(['back' => route('cng.stock')]);
    }
}
