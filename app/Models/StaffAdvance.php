<?php

namespace App\Models;

use App\Enums\AccountCode;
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

/**
 * Money given to staff before their salary. It is not an expense until a salary uses it.
 */
class StaffAdvance extends Model implements Document
{
    use CanBeCancelled, HasPaymentLines;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...$this->documentCasts(), 'amount' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function entryDrafts(): array
    {
        return $this->isCancelled() ? [] : [new EntryDraft('advance', CarbonImmutable::parse($this->date), [
            EntryLine::debit(Account::fixed(AccountCode::StaffAdvance), $this->amount, staffId: $this->staff_id),
            ...$this->moneyOut(PaymentPurpose::Payment),
        ])];
    }

    public static function entryRelations(): array
    {
        return ['paymentLines'];
    }

    public function entryTitle(): string
    {
        return __('enums.item_type.staff_advance');
    }

    public function entryDetail(): ?string
    {
        return collect([$this->staff->name, $this->note])->filter()->join(', ');
    }

    public function correctionUrl(): string
    {
        return route('expenses.advances.edit', $this);
    }

    public function logValues(): array
    {
        return array_filter([
            'date' => $this->date->toDateString(),
            'staff' => $this->staff()->value('name'),
            'amount' => $this->amount,
            'money_account' => $this->linesInWords(PaymentPurpose::Payment),
            'note' => $this->note,
        ], fn (?string $value): bool => $value !== null);
    }

    public function logSummary(): array
    {
        return ['type' => 'trans:enums.item_type.staff_advance', 'name' => (string) $this->staff()->value('name'), 'amount' => Money::format($this->amount)];
    }
}
