<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\Division;
use App\Enums\PaymentPurpose;
use App\Ledger\EntryDraft;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * The customer gave the CNG back, for a value both agreed on.
 */
class ContractReturn extends ContractEvent
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...$this->documentCasts(), 'agreed_value' => 'decimal:2', 'refund' => 'decimal:2', 'due_before' => 'decimal:2', 'interest_before' => 'decimal:2'];
    }

    public function shownAmount(): string
    {
        return $this->agreed_value;
    }

    /**
     * It becomes the cost of the CNG in stock.
     */
    public function hasPrivateAmount(): bool
    {
        return true;
    }

    /**
     * What the shop loses. Below zero the shop gains.
     */
    public static function loss(string $due, string $interest, string $agreedValue, string $refund): string
    {
        return Money::sub(Money::add($due, $refund), Money::add($interest, $agreedValue));
    }

    public function entryDrafts(): array
    {
        if ($this->isCancelled()) {
            return [];
        }

        $loss = self::loss($this->due_before, $this->interest_before, $this->agreed_value, $this->refund);
        $isLoss = Money::compare($loss, '0') > 0;

        return [new EntryDraft('return', CarbonImmutable::parse($this->date), [
            $this->debit(AccountCode::CngStock, $this->agreed_value),
            $this->debit(AccountCode::UnearnedInterest, $this->interest_before),
            $this->debit(AccountCode::SettlementLoss, $isLoss ? $loss : '0.00'),
            $this->credit(AccountCode::CustomerBaki, $this->due_before),
            ...$this->moneyOut(PaymentPurpose::Refund, Division::Cng),
            $this->credit(AccountCode::OtherIncome, $isLoss ? '0.00' : Money::negate($loss)),
        ])];
    }

    public function entryTitle(): string
    {
        return __('enums.item_type.contract_return');
    }

    public function logValues(): array
    {
        return $this->withoutEmpty([
            'agreed_value' => $this->agreed_value,
            'refund' => Money::isZero($this->refund) ? null : $this->refund,
            'money_account' => $this->linesInWords(PaymentPurpose::Refund),
        ]);
    }
}
