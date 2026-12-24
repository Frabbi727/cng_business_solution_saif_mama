<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\Division;
use App\Enums\PaymentPurpose;
use App\Ledger\EntryDraft;
use Carbon\CarbonImmutable;

/**
 * Money received from a customer on one contract.
 */
class CustomerPayment extends ContractEvent
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...$this->documentCasts(), 'amount' => 'decimal:2', 'interest_part' => 'decimal:2'];
    }

    public function shownAmount(): string
    {
        return $this->amount;
    }

    public function hasPrivateNote(): bool
    {
        return $this->settlement_id !== null;
    }

    public function entryDrafts(): array
    {
        return $this->isCancelled() ? [] : [new EntryDraft('payment', CarbonImmutable::parse($this->date), [
            ...$this->moneyIn(PaymentPurpose::Payment, Division::Cng),
            $this->credit(AccountCode::CustomerBaki, $this->amount),
            $this->debit(AccountCode::UnearnedInterest, $this->interest_part),
            $this->credit(AccountCode::InterestIncome, $this->interest_part),
        ])];
    }

    public function entryTitle(): string
    {
        return __('enums.item_type.customer_payment').' '.$this->receipt_no;
    }

    public function logValues(): array
    {
        return $this->withoutEmpty(['receipt_no' => $this->receipt_no, 'amount' => $this->amount, 'money_account' => $this->linesInWords(PaymentPurpose::Payment)]);
    }
}
