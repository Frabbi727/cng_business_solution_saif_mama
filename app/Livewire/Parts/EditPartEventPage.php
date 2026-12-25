<?php

namespace App\Livewire\Parts;

use App\Actions\Customers\CorrectCustomerPayment;
use App\Actions\Parts\CorrectPartSaleWaiver;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\HasPaymentLines;
use App\Models\BakiEvent;
use App\Models\CustomerPayment;
use App\Models\PartSaleWaiver;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Corrects one payment or maf on a parts bill.
 */
class EditPartEventPage extends Component
{
    use EditsDocument, HasPaymentLines;

    private const TYPES = [
        'customer_payment' => [CustomerPayment::class, CorrectCustomerPayment::class],
        'part_sale_waiver' => [PartSaleWaiver::class, CorrectPartSaleWaiver::class],
    ];

    #[Locked]
    public string $type;

    public function mount(string $type, int $id): void
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        $this->type = $type;
        $this->open($id);
    }

    protected function lineFields(): array
    {
        return ['lines'];
    }

    protected function document(): BakiEvent
    {
        return self::TYPES[$this->type][0]::query()->whereNotNull('part_sale_id')->with(['partSale.customer', 'paymentLines', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function correction(): string
    {
        return self::TYPES[$this->type][1];
    }

    /**
     * @param  BakiEvent  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        return [
            'date' => $document->date->toDateString(), 'amount' => $document->amount, 'note' => (string) $document->note,
            ...($document instanceof CustomerPayment ? ['lines' => $this->typedLines($document->paymentLines)] : []),
        ];
    }

    public function render(): View
    {
        $event = $this->document();

        return view('livewire.parts.edit-part-event-page', [
            'event' => $event,
            'change' => $event instanceof CustomerPayment ? 'payment' : 'waive',
            'accounts' => $this->moneyAccounts($event->paymentLines->pluck('money_account_id')),
        ])->title($event->entryTitle())->layoutData(['back' => route('parts.sales.show', $event->partSale)]);
    }
}
