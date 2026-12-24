<?php

namespace App\Livewire\Cng;

use App\Actions\Cng\CorrectContract;
use App\Enums\InterestMode;
use App\Enums\PaymentPurpose;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\HasSaleForm;
use App\Models\Contract;
use App\Models\ContractEvent;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

class EditContractPage extends Component
{
    use EditsDocument, HasSaleForm;

    public function mount(Contract $contract): void
    {
        $this->open($contract->id);
    }

    protected function document(): Contract
    {
        return Contract::query()->with(['customer', 'unit', 'paymentLines', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function correction(): string
    {
        return CorrectContract::class;
    }

    /**
     * @param  Contract  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        return [
            'date' => $document->date->toDateString(),
            'cng_unit_id' => (string) $document->cng_unit_id,
            'customer_id' => (string) $document->customer_id,
            'sale_price' => $document->sale_price,
            'discount_type' => $document->discount_type->value ?? '',
            'discount_value' => $document->discount_type === null ? '' : $document->discount_value,
            'down_payment' => $document->down_payment,
            'lines' => $this->typedLines($document->linesFor(PaymentPurpose::Payment)),
            'months' => (string) ($document->tenure_months ?: 12),
            'interest_rate' => $document->interest_rate,
            // Interest that follows the rate is worked out again. Typed interest stays as typed.
            'interest_total' => $document->interest_mode === InterestMode::Manual ? $document->interest_total : '',
            'first_due_date' => ($document->first_due_date ?? $document->date->addMonthNoOverflow())->toDateString(),
            'note' => (string) $document->note,
        ];
    }

    public function render(): View
    {
        $contract = $this->document();

        return view('livewire.cng.edit-contract-page', [
            ...$this->saleOptions($contract),
            'contract' => $contract,
            'accounts' => $this->moneyAccounts($contract->paymentLines->pluck('money_account_id')),
            'linked' => $contract->events()->reject(fn (ContractEvent $event): bool => $event->isCancelled())->map(fn (ContractEvent $event): string => implode(', ', array_filter([
                $event->entryTitle(), $event->date->format('d/m/Y'), Money::isZero($event->shownAmount()) ? null : Money::format($event->shownAmount()),
            ])))->all(),
        ])->title($contract->entryTitle());
    }
}
