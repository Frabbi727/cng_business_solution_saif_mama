<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\SupplierPaymentType;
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
 * Money paid to a supplier, or an advance that came back.
 */
class SupplierPayment extends Model implements Document
{
    use CanBeCancelled, HasPaymentLines;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...$this->documentCasts(), 'type' => SupplierPaymentType::class, 'amount' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function entryDrafts(): array
    {
        if ($this->isCancelled()) {
            return [];
        }

        $dena = Account::fixed(AccountCode::SupplierDena);
        $purpose = $this->type->purpose();

        return [new EntryDraft($this->type->value, CarbonImmutable::parse($this->date), $this->type === SupplierPaymentType::Paid
            ? [EntryLine::debit($dena, $this->amount, supplierId: $this->supplier_id), ...$this->moneyOut($purpose)]
            : [...$this->moneyIn($purpose), EntryLine::credit($dena, $this->amount, supplierId: $this->supplier_id)])];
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
        return collect([$this->supplier->name, $this->note])->filter()->join(', ');
    }

    public function correctionUrl(): string
    {
        return route('money.supplier-payments.edit', $this);
    }

    public function logValues(): array
    {
        return array_filter([
            'type' => $this->type->value,
            'date' => $this->date->toDateString(),
            'supplier' => $this->supplier()->value('name'),
            'amount' => $this->amount,
            'money_account' => $this->linesInWords($this->type->purpose()),
            'note' => $this->note,
        ], fn (?string $value): bool => $value !== null);
    }

    public function logSummary(): array
    {
        return ['type' => 'trans:enums.supplier_payment_type.'.$this->type->value, 'name' => (string) $this->supplier()->value('name'), 'amount' => Money::format($this->amount)];
    }
}
