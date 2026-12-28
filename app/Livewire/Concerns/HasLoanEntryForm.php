<?php

namespace App\Livewire\Concerns;

use App\Enums\LoanEntryType;
use App\Models\Loan;
use App\Services\LoanCalculator;
use App\Support\Day;
use App\Support\Typed;

/**
 * The boxes of something that happens on a loan. Pair with <x-loan-entry-fields>.
 */
trait HasLoanEntryForm
{
    use HasPaymentLines, SplitsPayment;

    abstract protected function loan(): Loan;

    abstract protected function entryType(): LoanEntryType;

    protected function lineFields(): array
    {
        return ['lines'];
    }

    /**
     * The entry that is being corrected, if any. It does not count yet.
     */
    protected function correctedEntry(): ?int
    {
        return null;
    }

    protected function suggestedSplit(string $amount): ?array
    {
        $day = Day::parse(Typed::text($this->form['date'] ?? null)) ?? today()->toImmutable();

        return $this->entryType() === LoanEntryType::Repaid ? app(LoanCalculator::class)->suggest($this->loan(), $amount, $day, $this->correctedEntry()) : null;
    }
}
