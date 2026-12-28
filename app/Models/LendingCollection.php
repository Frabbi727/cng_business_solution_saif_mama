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
 * Lent money that came back, where only the interest is income. Or a part that was let go, where no money moves and it is a loss.
 */
class LendingCollection extends Model implements Document
{
    use CanBeCancelled, HasPaymentLines;

    protected $guarded = ['id'];

    protected $attributes = ['is_waived' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...$this->documentCasts(), 'amount' => 'decimal:2', 'principal' => 'decimal:2', 'interest' => 'decimal:2', 'is_waived' => 'boolean'];
    }

    /**
     * @return BelongsTo<Lending, $this>
     */
    public function lending(): BelongsTo
    {
        return $this->belongsTo(Lending::class);
    }

    public function entryDrafts(): array
    {
        if ($this->isCancelled()) {
            return [];
        }

        $lent = EntryLine::credit(Account::fixed(AccountCode::MoneyLent), $this->principal, borrowerId: $this->lending->borrower_id);

        if ($this->is_waived) {
            return [new EntryDraft('lending_waived', CarbonImmutable::parse($this->date), [EntryLine::debit(Account::fixed(AccountCode::SettlementLoss), $this->principal), $lent])];
        }

        return [new EntryDraft('lending_back', CarbonImmutable::parse($this->date), [
            ...$this->moneyIn(PaymentPurpose::Payment),
            $lent,
            EntryLine::credit(Account::fixed(AccountCode::LendingInterest), $this->interest),
        ])];
    }

    public static function entryRelations(): array
    {
        return ['paymentLines', 'lending'];
    }

    public function entryTitle(): string
    {
        return __($this->titleKey());
    }

    private function titleKey(): string
    {
        return $this->is_waived ? 'loans.lending_waived' : 'enums.item_type.lending_collection';
    }

    public function entryDetail(): ?string
    {
        return collect([$this->lending->borrower->name, $this->lending->description, $this->note])->filter()->join(', ');
    }

    public function correctionUrl(): string
    {
        return route('loans.lent.back.edit', $this);
    }

    public function logValues(): array
    {
        return array_filter([
            'date' => $this->date->toDateString(),
            'borrower' => $this->borrowerName(),
            'amount' => $this->amount,
            'principal' => $this->is_waived ? null : $this->principal,
            'interest' => $this->is_waived ? null : $this->interest,
            'money_account' => $this->is_waived ? null : $this->linesInWords(PaymentPurpose::Payment),
            'note' => $this->note,
        ], fn (?string $value): bool => $value !== null);
    }

    public function logSummary(): array
    {
        return ['type' => 'trans:'.$this->titleKey(), 'name' => $this->borrowerName(), 'amount' => Money::format($this->amount)];
    }

    private function borrowerName(): string
    {
        return (string) Borrower::query()->whereHas('lendings', fn ($lending) => $lending->whereKey($this->lending_id))->value('name');
    }
}
