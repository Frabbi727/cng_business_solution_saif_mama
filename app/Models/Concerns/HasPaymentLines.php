<?php

namespace App\Models\Concerns;

use App\Enums\Division;
use App\Enums\PaymentPurpose;
use App\Ledger\EntryLine;
use App\Models\MoneyAccount;
use App\Models\PaymentLine;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A document whose money can come from, or go to, several money accounts.
 */
trait HasPaymentLines
{
    /**
     * @return MorphMany<PaymentLine, $this>
     */
    public function paymentLines(): MorphMany
    {
        return $this->morphMany(PaymentLine::class, 'source')->orderBy('id');
    }

    /**
     * @return Collection<int, PaymentLine>
     */
    public function linesFor(PaymentPurpose $purpose): Collection
    {
        return $this->paymentLines->where('purpose', $purpose)->values();
    }

    public function paidFor(PaymentPurpose $purpose): string
    {
        return Money::sum($this->linesFor($purpose)->pluck('amount'));
    }

    /**
     * @param  list<array{money_account_id: int, amount: string, note?: string}>  $lines
     */
    public function setLines(PaymentPurpose $purpose, array $lines): void
    {
        $this->paymentLines()->where('purpose', $purpose)->delete();
        $this->paymentLines()->createMany(array_map(fn (array $line): array => [...$line, 'purpose' => $purpose], $lines));
        $this->unsetRelation('paymentLines');
    }

    /**
     * Money going out of the accounts.
     *
     * @return list<EntryLine>
     */
    protected function moneyOut(PaymentPurpose $purpose, Division $division = Division::Common): array
    {
        return $this->linesFor($purpose)
            ->map(fn (PaymentLine $line): EntryLine => EntryLine::credit(MoneyAccount::ledgerAccount($line->money_account_id), $line->amount, $division))->all();
    }

    /**
     * Money coming into the accounts.
     *
     * @return list<EntryLine>
     */
    protected function moneyIn(PaymentPurpose $purpose, Division $division = Division::Common): array
    {
        return $this->linesFor($purpose)
            ->map(fn (PaymentLine $line): EntryLine => EntryLine::debit(MoneyAccount::ledgerAccount($line->money_account_id), $line->amount, $division))->all();
    }

    /**
     * Such as "Cash ৳600, bKash ৳300 (TrxID 9X1)". Null when no money moved.
     */
    public function linesInWords(PaymentPurpose $purpose): ?string
    {
        $this->loadMissing('paymentLines.moneyAccount');

        return $this->linesFor($purpose)
            ->map(fn (PaymentLine $line): string => $line->moneyAccount->name.' '.Money::format($line->amount).($line->note === null ? '' : " ({$line->note})"))->join(', ') ?: null;
    }
}
