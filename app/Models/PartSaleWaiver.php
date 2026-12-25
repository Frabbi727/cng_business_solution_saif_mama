<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Ledger\EntryDraft;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Maf on a parts bill. It is a loss of the parts business, never a payment.
 */
class PartSaleWaiver extends BakiEvent
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...$this->documentCasts(), 'amount' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<PartSale, $this>
     */
    public function partSale(): BelongsTo
    {
        return $this->belongsTo(PartSale::class);
    }

    public function bill(): PartSale
    {
        return $this->partSale;
    }

    public function shownAmount(): string
    {
        return $this->amount;
    }

    public function entryDrafts(): array
    {
        return $this->isCancelled() ? [] : [new EntryDraft('waiver', CarbonImmutable::parse($this->date), [
            $this->debit(AccountCode::SettlementLoss, $this->amount),
            $this->credit(AccountCode::CustomerBaki, $this->amount),
        ])];
    }

    public static function entryRelations(): array
    {
        return ['partSale'];
    }

    public function entryTitle(): string
    {
        return __('enums.item_type.part_sale_waiver');
    }

    public function logValues(): array
    {
        return $this->withoutEmpty(['amount' => $this->amount]);
    }
}
