<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\Division;
use App\Enums\PaymentPurpose;
use App\Ledger\EntryDraft;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Parts a customer gave back. Without a bill they were sold before the app, and all of the value is refunded.
 */
class PartReturn extends BakiEvent
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...$this->documentCasts(), 'value' => 'decimal:2', 'refund' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<PartSale, $this>
     */
    public function partSale(): BelongsTo
    {
        return $this->belongsTo(PartSale::class);
    }

    /**
     * @return HasMany<PartReturnItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PartReturnItem::class)->orderBy('id');
    }

    public function bill(): ?PartSale
    {
        return $this->partSale;
    }

    protected function division(): Division
    {
        return Division::Parts;
    }

    public function shownAmount(): string
    {
        return $this->value;
    }

    /**
     * What goes back into stock.
     */
    public function costBack(): string
    {
        return Money::sum($this->items->where('back_to_stock', true)->pluck('cost'));
    }

    public function entryDrafts(): array
    {
        if ($this->isCancelled()) {
            return [];
        }

        $discount = Money::sum($this->items->pluck('discount'));
        // A buyer without a name has no baki, so the money goes straight back.
        $hasBaki = $this->partSale?->customer_id !== null;

        return EntryDraft::unlessEmpty(new EntryDraft('return', CarbonImmutable::parse($this->date), [
            $this->debit(AccountCode::PartsSales, Money::add($this->value, $discount)),
            $this->credit(AccountCode::DiscountGiven, $discount),
            ...($hasBaki ? [$this->credit(AccountCode::CustomerBaki, $this->value), $this->debit(AccountCode::CustomerBaki, $this->refund)] : []),
            ...$this->moneyOut(PaymentPurpose::Refund, Division::Parts),
            $this->debit(AccountCode::PartsStock, $this->costBack()),
            $this->credit(AccountCode::PartsCost, $this->costBack()),
        ]));
    }

    public static function entryRelations(): array
    {
        return ['partSale', 'items', 'paymentLines'];
    }

    public function entryTitle(): string
    {
        return __('enums.item_type.part_return');
    }

    public function correctionUrl(): string
    {
        return route('parts.returns.edit', $this);
    }

    public function logValues(): array
    {
        $this->load(['items.part.brand', 'items.part.unit']);

        return $this->withoutEmpty([
            'items' => $this->items->map(fn (PartReturnItem $item): string => $item->describe())->join('; '),
            'amount' => $this->value,
            'refund' => Money::isZero($this->refund) ? null : $this->refund,
            'money_account' => $this->linesInWords(PaymentPurpose::Refund),
        ]);
    }
}
