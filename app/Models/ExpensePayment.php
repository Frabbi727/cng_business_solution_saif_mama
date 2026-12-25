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
 * Money paid for an expense, at once or later.
 */
class ExpensePayment extends Model implements Document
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
     * @return BelongsTo<Expense, $this>
     */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function entryDrafts(): array
    {
        return $this->isCancelled() ? [] : [new EntryDraft('payment', CarbonImmutable::parse($this->date), [
            EntryLine::debit(Account::fixed(AccountCode::UnpaidBills), $this->amount),
            ...$this->moneyOut(PaymentPurpose::Payment),
        ])];
    }

    public static function entryRelations(): array
    {
        return ['paymentLines'];
    }

    public function entryTitle(): string
    {
        return __('enums.item_type.expense_payment').': '.$this->expense->entryTitle();
    }

    public function entryDetail(): ?string
    {
        return collect([$this->expense->entryDetail(), $this->note])->filter()->join(', ');
    }

    public function correctionUrl(): string
    {
        return route('expenses.payments.edit', $this);
    }

    public function logValues(): array
    {
        return array_filter([
            'date' => $this->date->toDateString(),
            'amount' => $this->amount,
            'money_account' => $this->linesInWords(PaymentPurpose::Payment),
            'note' => $this->note,
        ], fn (?string $value): bool => $value !== null);
    }

    public function logSummary(): array
    {
        return [...$this->expense()->firstOrFail()->logSummary(), 'type' => 'trans:enums.item_type.expense_payment', 'amount' => Money::format($this->amount)];
    }
}
