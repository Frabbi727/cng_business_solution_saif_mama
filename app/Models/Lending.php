<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\LendingInterest;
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
 * Money lent to someone. The interest is only what was agreed: it is income when it comes in.
 */
class Lending extends Model implements Document
{
    use CanBeCancelled, HasPaymentLines;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            ...$this->documentCasts(), 'amount' => 'decimal:2', 'already_running' => 'boolean', 'return_date' => 'immutable_date',
            'interest_type' => LendingInterest::class, 'interest_value' => 'decimal:2', 'interest' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Borrower, $this>
     */
    public function borrower(): BelongsTo
    {
        return $this->belongsTo(Borrower::class);
    }

    /**
     * @return HasMany<LendingCollection, $this>
     */
    public function collections(): HasMany
    {
        return $this->hasMany(LendingCollection::class);
    }

    public function entryDrafts(): array
    {
        if ($this->isCancelled()) {
            return [];
        }

        // Money lent before the app was used came from the owner, not from an account of today.
        return [new EntryDraft('lent', CarbonImmutable::parse($this->date), [
            EntryLine::debit(Account::fixed(AccountCode::MoneyLent), $this->amount, borrowerId: $this->borrower_id),
            ...($this->already_running ? [EntryLine::credit(Account::fixed(AccountCode::OwnerCapital), $this->amount)] : $this->moneyOut(PaymentPurpose::Payment)),
        ])];
    }

    public static function entryRelations(): array
    {
        return ['paymentLines'];
    }

    public function entryTitle(): string
    {
        return __('enums.item_type.lending');
    }

    public function entryDetail(): ?string
    {
        return collect([$this->borrower->name, $this->description, $this->note])->filter()->join(', ');
    }

    public function correctionUrl(): string
    {
        return route('loans.lent.lendings.edit', $this);
    }

    public function logValues(): array
    {
        return array_filter([
            'date' => $this->date->toDateString(),
            'borrower' => $this->borrower()->value('name'),
            'description' => $this->description,
            'amount' => $this->amount,
            'interest' => Money::isZero($this->interest) ? null : $this->interest,
            'return_date' => $this->return_date?->toDateString(),
            'money_account' => $this->already_running ? __('loans.already_running') : $this->linesInWords(PaymentPurpose::Payment),
            'note' => $this->note,
        ], fn (?string $value): bool => $value !== null);
    }

    public function logSummary(): array
    {
        return ['type' => 'trans:enums.item_type.lending', 'name' => (string) $this->borrower()->value('name'), 'amount' => Money::format($this->amount)];
    }
}
