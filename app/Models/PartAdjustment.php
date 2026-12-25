<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\Division;
use App\Enums\PartAdjustmentReason;
use App\Ledger\Document;
use App\Ledger\EntryDraft;
use App\Ledger\EntryLine;
use App\Models\Concerns\CanBeCancelled;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stock that was counted, or found damaged. A count holds what was really there, and PartReplay works out the difference.
 */
class PartAdjustment extends Model implements Document
{
    use CanBeCancelled;

    protected $guarded = ['id'];

    /** Cost is for the owner, so it never leaves the server with the model. */
    protected $hidden = ['value_change'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...$this->documentCasts(), 'reason' => PartAdjustmentReason::class, 'counted_qty' => 'decimal:3', 'qty_change' => 'decimal:3', 'value_change' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Part, $this>
     */
    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function document(): self
    {
        return $this;
    }

    /**
     * What it is worth, without a sign.
     */
    public function shownAmount(): string
    {
        return ltrim($this->value_change, '-');
    }

    public function entryDrafts(): array
    {
        if ($this->isCancelled()) {
            return [];
        }

        $isLoss = Money::compare($this->value_change, '0') < 0;
        [$debit, $credit] = $isLoss ? [AccountCode::StockLoss, AccountCode::PartsStock] : [AccountCode::PartsStock, AccountCode::StockLoss];

        return EntryDraft::unlessEmpty(new EntryDraft('adjustment', CarbonImmutable::parse($this->date), [
            EntryLine::debit(Account::fixed($debit), $this->shownAmount(), Division::Parts),
            EntryLine::credit(Account::fixed($credit), $this->shownAmount(), Division::Parts),
        ]));
    }

    public static function entryRelations(): array
    {
        return [];
    }

    public function entryTitle(): string
    {
        return $this->reason->label();
    }

    public function entryDetail(): ?string
    {
        return collect([$this->part->fullName(), $this->note])->filter()->join(', ');
    }

    public function correctionUrl(): string
    {
        return route('parts.count.edit', $this);
    }

    public function logValues(): array
    {
        return array_filter([
            'date' => $this->date->toDateString(),
            'part' => $this->part()->firstOrFail()->fullName(),
            'counted_qty' => $this->counted_qty,
            'qty_change' => $this->qty_change,
            'amount' => $this->value_change,
            'note' => $this->note,
        ], fn (?string $value): bool => $value !== null);
    }

    public function logSummary(): array
    {
        return ['type' => 'trans:enums.part_adjustment_reason.'.$this->reason->value, 'name' => $this->part()->firstOrFail()->fullName(), 'amount' => Money::format($this->value_change)];
    }
}
