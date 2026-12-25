<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\CustomerAdvanceType;
use App\Ledger\Document;
use App\Ledger\EntryDraft;
use App\Ledger\EntryLine;
use App\Models\Concerns\CanBeCancelled;
use App\Models\Concerns\HasPaymentLines;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money a customer left with the shop for later bills, or got back. The shop owes it until a bill uses it.
 */
class CustomerAdvance extends Model implements Document
{
    use CanBeCancelled, HasPaymentLines;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...$this->documentCasts(), 'type' => CustomerAdvanceType::class, 'amount' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function entryDrafts(): array
    {
        if ($this->isCancelled()) {
            return [];
        }

        $account = Account::fixed(AccountCode::CustomerAdvance);

        return [new EntryDraft('customer_advance', CarbonImmutable::parse($this->date), $this->type === CustomerAdvanceType::Received
            ? [...$this->moneyIn($this->type->purpose()), EntryLine::credit($account, $this->amount, customerId: $this->customer_id)]
            : [EntryLine::debit($account, $this->amount, customerId: $this->customer_id), ...$this->moneyOut($this->type->purpose())])];
    }

    public static function entryRelations(): array
    {
        return ['paymentLines'];
    }

    public function entryTitle(): string
    {
        return $this->type->label();
    }

    public function entryDetail(): ?string
    {
        return collect([$this->customer->name, $this->note])->filter()->join(', ');
    }

    public function correctionUrl(): string
    {
        return route('people.advances.edit', $this);
    }

    public function logValues(): array
    {
        return array_filter([
            'date' => $this->date->toDateString(),
            'customer' => $this->customer()->value('name'),
            'amount' => $this->amount,
            'money_account' => $this->linesInWords($this->type->purpose()),
            'note' => $this->note,
        ], fn (?string $value): bool => $value !== null);
    }

    public function logSummary(): array
    {
        return ['type' => 'trans:enums.customer_advance_type.'.$this->type->value, 'name' => (string) $this->customer()->value('name'), 'amount' => Money::format($this->amount)];
    }
}
