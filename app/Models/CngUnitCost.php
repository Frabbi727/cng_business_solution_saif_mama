<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\Division;
use App\Enums\PaymentPurpose;
use App\Enums\UnitCostType;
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
 * Money spent on a CNG after it was bought and before it is sold, such as registration.
 */
class CngUnitCost extends Model implements Document
{
    use CanBeCancelled, HasPaymentLines;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...$this->documentCasts(), 'type' => UnitCostType::class, 'amount' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<CngUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(CngUnit::class, 'cng_unit_id');
    }

    public function entryDrafts(): array
    {
        return $this->isCancelled() ? [] : [new EntryDraft('unit_cost', CarbonImmutable::parse($this->date), [
            EntryLine::debit(Account::fixed(AccountCode::CngStock), $this->amount, Division::Cng),
            ...$this->moneyOut(PaymentPurpose::ExtraCost, Division::Cng),
        ])];
    }

    public static function entryRelations(): array
    {
        return ['paymentLines'];
    }

    public function entryTitle(): string
    {
        return __('enums.item_type.cng_unit_cost');
    }

    public function entryDetail(): ?string
    {
        return collect([$this->name ?? $this->type->label(), $this->unit->chassis_no, $this->note])->filter()->join(', ');
    }

    public function correctionUrl(): string
    {
        return route('cng.costs.edit', $this);
    }

    public function logValues(): array
    {
        return array_filter([
            'date' => $this->date->toDateString(),
            'chassis_no' => $this->unit->chassis_no,
            'type' => $this->type->value,
            'name' => $this->name,
            'amount' => $this->amount,
            'paid_from' => $this->linesInWords(PaymentPurpose::ExtraCost),
            'note' => $this->note,
        ], fn (?string $value): bool => $value !== null);
    }

    public function logSummary(): array
    {
        return ['type' => 'trans:enums.item_type.cng_unit_cost', 'name' => $this->name ?? 'trans:'.$this->type->labelKey(), 'amount' => Money::format($this->amount)];
    }
}
