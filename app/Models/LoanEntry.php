<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\LoanEntryType;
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
 * One thing that happened on a loan. Only interest is a cost, never the principal.
 */
class LoanEntry extends Model implements Document
{
    use CanBeCancelled, HasPaymentLines;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...$this->documentCasts(), 'type' => LoanEntryType::class, 'amount' => 'decimal:2', 'principal' => 'decimal:2', 'interest' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Loan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /**
     * How much more is owed because of this. Below zero when it was paid back or let go.
     */
    public function owedChange(): string
    {
        return in_array($this->type, [LoanEntryType::Repaid, LoanEntryType::Waived], true) ? Money::negate($this->principal) : $this->amount;
    }

    public function entryDrafts(): array
    {
        if ($this->isCancelled()) {
            return [];
        }

        $loans = Account::fixed(AccountCode::LoansTaken);
        $interest = Account::fixed(AccountCode::LoanInterest);

        return [new EntryDraft('loan_'.$this->type->value, CarbonImmutable::parse($this->date), match ($this->type) {
            LoanEntryType::Taken => [...$this->moneyIn(PaymentPurpose::Payment), EntryLine::credit($loans, $this->amount, loanId: $this->loan_id)],
            // The money of an older loan was already spent on what the owner has in the shop.
            LoanEntryType::Owed => [EntryLine::debit(Account::fixed(AccountCode::OwnerCapital), $this->amount), EntryLine::credit($loans, $this->amount, loanId: $this->loan_id)],
            LoanEntryType::Repaid => [EntryLine::debit($loans, $this->principal, loanId: $this->loan_id), EntryLine::debit($interest, $this->interest), ...$this->moneyOut(PaymentPurpose::Payment)],
            LoanEntryType::Waived => [EntryLine::debit($loans, $this->amount, loanId: $this->loan_id), EntryLine::credit(Account::fixed(AccountCode::OtherIncome), $this->amount)],
            LoanEntryType::Interest => [EntryLine::debit($interest, $this->amount), EntryLine::credit($loans, $this->amount, loanId: $this->loan_id)],
        })];
    }

    public static function entryRelations(): array
    {
        return ['paymentLines'];
    }

    public function entryTitle(): string
    {
        return $this->type->label();
    }

    public function entryDetail(): ?string
    {
        return collect([$this->loan->name, $this->loan->lender, $this->note])->filter()->join(', ');
    }

    public function correctionUrl(): string
    {
        return route('loans.taken.entries.edit', $this);
    }

    public function logValues(): array
    {
        return array_filter([
            'date' => $this->date->toDateString(),
            'loan' => (string) $this->loan()->value('name'),
            'amount' => $this->amount,
            'principal' => $this->type === LoanEntryType::Repaid ? $this->principal : null,
            'interest' => $this->type === LoanEntryType::Repaid ? $this->interest : null,
            'money_account' => $this->type->movesMoney() ? $this->linesInWords(PaymentPurpose::Payment) : null,
            'note' => $this->note,
        ], fn (?string $value): bool => $value !== null);
    }

    public function logSummary(): array
    {
        return ['type' => 'trans:'.$this->type->labelKey(), 'name' => (string) $this->loan()->value('name'), 'amount' => Money::format($this->amount)];
    }
}
