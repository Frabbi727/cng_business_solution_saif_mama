<?php

namespace App\Livewire\Cng;

use App\Actions\Cng\CorrectContractAdjustment;
use App\Actions\Cng\CorrectContractReschedule;
use App\Actions\Cng\CorrectContractReturn;
use App\Actions\Customers\CorrectCustomerPayment;
use App\Enums\AdjustmentType;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\HasPaymentLines;
use App\Models\ContractAdjustment;
use App\Models\ContractEvent;
use App\Models\ContractReschedule;
use App\Models\ContractReturn;
use App\Models\CustomerPayment;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Corrects one payment, maf, late fee, settlement, change of dates or return.
 */
class EditContractEventPage extends Component
{
    use EditsDocument, HasPaymentLines;

    private const TYPES = [
        'customer_payment' => [CustomerPayment::class, CorrectCustomerPayment::class],
        'contract_adjustment' => [ContractAdjustment::class, CorrectContractAdjustment::class],
        'contract_reschedule' => [ContractReschedule::class, CorrectContractReschedule::class],
        'contract_return' => [ContractReturn::class, CorrectContractReturn::class],
    ];

    #[Locked]
    public string $type;

    public function mount(string $type, int $id): void
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        $this->type = $type;
        $this->open($id);
        $event = $this->document();

        if ($event instanceof CustomerPayment && $event->settlement_id !== null) {
            $settlement = ContractAdjustment::query()->where('settlement_id', $event->settlement_id)->firstOrFail();
            $this->redirect($settlement->correctionUrl());
        }
    }

    protected function lineFields(): array
    {
        return ['lines'];
    }

    protected function document(): ContractEvent
    {
        return self::TYPES[$this->type][0]::query()->whereNotNull('contract_id')->with(['contract.customer', 'paymentLines', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function correction(): string
    {
        return self::TYPES[$this->type][1];
    }

    /**
     * @param  ContractEvent  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        return ['date' => $document->date->toDateString(), 'note' => (string) $document->note, ...match (true) {
            $document instanceof CustomerPayment => ['amount' => $document->amount, 'lines' => $this->typedLines($document->paymentLines)],
            $document instanceof ContractReschedule => ['months' => (string) $document->months, 'first_due_date' => $document->first_due_date->toDateString()],
            $document instanceof ContractReturn => ['agreed_value' => $document->agreed_value, 'refund' => $document->refund, 'lines' => $this->typedLines($document->paymentLines)],
            $document->settlement_id !== null => [
                'received' => $document->settlementPayment()->amount ?? '0.00',
                'lines' => $this->typedLines($document->settlementPayment()->paymentLines ?? collect()),
            ],
            $document->type === AdjustmentType::Charge => ['amount' => $document->amount, 'due_date' => $document->due_date->toDateString()],
            default => ['amount' => $document->amount],
        }];
    }

    /**
     * Which boxes to show.
     */
    private function change(ContractEvent $event): string
    {
        return match (true) {
            $event instanceof CustomerPayment => 'payment',
            $event instanceof ContractReschedule => 'dates',
            $event instanceof ContractReturn => 'return',
            $event->settlement_id !== null => 'settle',
            $event->type === AdjustmentType::Charge => 'fee',
            default => 'waive',
        };
    }

    public function render(): View
    {
        $event = $this->document();
        $used = $event instanceof ContractAdjustment ? $event->settlementPayment()?->paymentLines : $event->paymentLines;

        return view('livewire.cng.edit-contract-event-page', [
            'event' => $event,
            'change' => $this->change($event),
            'accounts' => $this->moneyAccounts($used?->pluck('money_account_id') ?? []),
        ])->title($event->entryTitle())->layoutData(['back' => route('cng.contracts.show', $event->contract)]);
    }
}
