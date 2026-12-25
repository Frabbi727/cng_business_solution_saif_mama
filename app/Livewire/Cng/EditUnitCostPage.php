<?php

namespace App\Livewire\Cng;

use App\Actions\Cng\CorrectUnitCost;
use App\Enums\PaymentPurpose;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\HasPaymentLines;
use App\Models\CngUnitCost;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

class EditUnitCostPage extends Component
{
    use EditsDocument, HasPaymentLines;

    public function mount(CngUnitCost $cngUnitCost): void
    {
        $this->open($cngUnitCost->id);
    }

    protected function lineFields(): array
    {
        return ['lines'];
    }

    protected function document(): CngUnitCost
    {
        return CngUnitCost::query()->with(['unit', 'paymentLines', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function correction(): string
    {
        return CorrectUnitCost::class;
    }

    /**
     * @param  CngUnitCost  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        return [
            'date' => $document->date->toDateString(),
            'type' => $document->type->value,
            'name' => (string) $document->name,
            'amount' => $document->amount,
            'lines' => $this->typedLines($document->linesFor(PaymentPurpose::ExtraCost)),
            'note' => (string) $document->note,
        ];
    }

    public function render(): View
    {
        $cost = $this->document();

        return view('livewire.cng.edit-unit-cost-page', ['cost' => $cost, 'accounts' => $this->moneyAccounts($cost->paymentLines->pluck('money_account_id'))])
            ->title($cost->entryTitle())->layoutData(['back' => route('cng.stock.show', $cost->cng_unit_id)]);
    }
}
