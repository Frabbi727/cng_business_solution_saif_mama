<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\Division;
use App\Enums\PaymentPurpose;
use App\Ledger\Document;
use App\Ledger\EntryDraft;
use App\Ledger\EntryLine;
use App\Models\Concerns\CanBeCancelled;
use App\Models\Concerns\HasPaymentLines;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Products that went back to a supplier. Their value lowers the dena, less the money that came back at once.
 */
class SupplierReturn extends Model implements Document
{
    use CanBeCancelled, HasPaymentLines;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...$this->documentCasts(), 'value' => 'decimal:2', 'refund' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return HasMany<SupplierReturnItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SupplierReturnItem::class)->orderBy('id');
    }

    /**
     * The goods leave at what they cost. What the supplier gives above or below that is won or lost on the stock.
     */
    public function entryDrafts(): array
    {
        if ($this->isCancelled()) {
            return [];
        }

        $dena = Account::fixed(AccountCode::SupplierDena);
        $cost = Money::sum($this->items->pluck('cost'));
        $lost = Money::sub($cost, $this->value);
        $stockLoss = Account::fixed(AccountCode::StockLoss);

        return [new EntryDraft('supplier_return', CarbonImmutable::parse($this->date), [
            EntryLine::debit($dena, $this->value, Division::Parts, supplierId: $this->supplier_id),
            EntryLine::credit(Account::fixed(AccountCode::PartsStock), $cost, Division::Parts),
            Money::compare($lost, '0') > 0 ? EntryLine::debit($stockLoss, $lost, Division::Parts) : EntryLine::credit($stockLoss, Money::negate($lost), Division::Parts),
            ...$this->moneyIn(PaymentPurpose::Refund, Division::Parts),
            EntryLine::credit($dena, $this->refund, Division::Parts, supplierId: $this->supplier_id),
        ])];
    }

    public static function entryRelations(): array
    {
        return ['items', 'paymentLines'];
    }

    public function entryTitle(): string
    {
        return __('enums.item_type.supplier_return');
    }

    public function entryDetail(): ?string
    {
        return collect([$this->supplier->name, $this->note])->filter()->join(', ');
    }

    public function correctionUrl(): string
    {
        return route('parts.supplier-returns.edit', $this);
    }

    public function logValues(): array
    {
        $this->load(['supplier', 'items.part.brand', 'items.part.unit']);

        return array_filter([
            'date' => $this->date->toDateString(),
            'supplier' => $this->supplier->name,
            'items' => $this->items->map(fn (SupplierReturnItem $item): string => $item->describe())->join('; '),
            'amount' => $this->value,
            'refund' => Money::isZero($this->refund) ? null : $this->refund,
            'money_account' => $this->linesInWords(PaymentPurpose::Refund),
            'note' => $this->note,
        ], fn (?string $value): bool => $value !== null);
    }

    public function logSummary(): array
    {
        return ['type' => 'trans:enums.item_type.supplier_return', 'name' => (string) $this->supplier()->value('name'), 'amount' => Money::format($this->value)];
    }
}
