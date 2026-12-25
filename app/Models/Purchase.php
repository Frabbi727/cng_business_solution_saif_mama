<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\Division;
use App\Enums\PaymentPurpose;
use App\Enums\UnitStatus;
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

class Purchase extends Model implements Document
{
    use CanBeCancelled, HasPaymentLines;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...$this->documentCasts(), 'division' => Division::class, 'goods_total' => 'decimal:2', 'extra_cost' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return HasMany<CngUnit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(CngUnit::class);
    }

    /**
     * @return HasMany<PurchaseItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class)->orderBy('id');
    }

    public function entryDrafts(): array
    {
        if ($this->isCancelled()) {
            return [];
        }

        $dena = Account::fixed(AccountCode::SupplierDena);
        $stock = Account::fixed($this->division === Division::Parts ? AccountCode::PartsStock : AccountCode::CngStock);

        return [new EntryDraft('purchase', CarbonImmutable::parse($this->date), [
            EntryLine::debit($stock, Money::add($this->goods_total, $this->extra_cost), $this->division),
            EntryLine::credit($dena, $this->goods_total, $this->division, supplierId: $this->supplier_id),
            EntryLine::debit($dena, $this->paidFor(PaymentPurpose::Payment), $this->division, supplierId: $this->supplier_id),
            ...$this->moneyOut(PaymentPurpose::Payment, $this->division),
            ...$this->moneyOut(PaymentPurpose::ExtraCost, $this->division),
        ])];
    }

    public static function entryRelations(): array
    {
        return ['paymentLines'];
    }

    public function entryTitle(): string
    {
        return __('enums.item_type.purchase').' '.$this->purchase_no;
    }

    public function entryDetail(): ?string
    {
        return collect([$this->supplier->name, $this->invoice_no, $this->note])->filter()->join(', ');
    }

    public function correctionUrl(): string
    {
        return route($this->division === Division::Parts ? 'parts.purchases.edit' : 'cng.purchases.edit', $this);
    }

    public function logValues(): array
    {
        $this->load(['supplier', 'units' => fn ($query) => $query->where('status', '<>', UnitStatus::Cancelled)->orderBy('id'), 'units.brand', 'units.cngModel', 'units.color', 'items.part.brand', 'items.part.unit']);

        $unitSum = function (string $column): ?string {
            $sum = Money::sum($this->units->pluck($column)->all());

            return Money::isZero($sum) ? null : $sum;
        };

        return array_filter([
            'date' => $this->date->toDateString(),
            'supplier' => $this->supplier->name,
            'invoice_no' => $this->invoice_no,
            'units' => $this->units->map(fn (CngUnit $unit): string => $unit->describe())->join('; ') ?: null,
            'items' => $this->items->map(fn (PurchaseItem $item): string => $item->describe())->join('; ') ?: null,
            'goods_total' => $this->goods_total,
            'carrying_cost' => $unitSum('carrying_cost'),
            'decoration_cost' => $unitSum('decoration_cost'),
            'extra_cost' => $this->division === Division::Cng || Money::isZero($this->extra_cost) ? null : $this->extra_cost,
            'extra_paid_from' => $this->linesInWords(PaymentPurpose::ExtraCost),
            'paid_from' => $this->linesInWords(PaymentPurpose::Payment),
            'note' => $this->note,
        ], fn (?string $value): bool => $value !== null);
    }

    public function logSummary(): array
    {
        return ['type' => 'trans:enums.item_type.purchase', 'name' => $this->purchase_no, 'amount' => Money::format($this->goods_total)];
    }
}
