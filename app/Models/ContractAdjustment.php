<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\AdjustmentType;
use App\Ledger\EntryDraft;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Maf or a late fee on a contract.
 */
class ContractAdjustment extends ContractEvent
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            ...$this->documentCasts(), 'type' => AdjustmentType::class, 'amount' => 'decimal:2', 'interest_part' => 'decimal:2', 'loss_part' => 'decimal:2', 'due_date' => 'immutable_date',
        ];
    }

    public function shownAmount(): string
    {
        return $this->amount;
    }

    public function entryDrafts(): array
    {
        if ($this->isCancelled() || Money::isZero($this->amount)) {
            return [];
        }

        return [new EntryDraft($this->type->value, CarbonImmutable::parse($this->date), $this->type === AdjustmentType::Waiver ? [
            $this->debit(AccountCode::UnearnedInterest, $this->interest_part),
            $this->debit(AccountCode::SettlementLoss, $this->loss_part),
            $this->credit(AccountCode::CustomerBaki, $this->amount),
        ] : [
            $this->debit(AccountCode::CustomerBaki, $this->amount),
            $this->credit(AccountCode::OtherIncome, $this->amount),
        ])];
    }

    public function entryTitle(): string
    {
        return $this->settlement_id === null ? $this->type->label() : __('cng.settlement');
    }

    public function logSummary(): array
    {
        return [...parent::logSummary(), 'type' => $this->settlement_id === null ? 'trans:enums.adjustment_type.'.$this->type->value : 'trans:cng.settlement'];
    }

    /**
     * The payment received in the same settlement. Null when nothing was received.
     */
    public function settlementPayment(): ?CustomerPayment
    {
        return $this->settlement_id === null ? null : CustomerPayment::query()->standing()->where('settlement_id', $this->settlement_id)->first();
    }

    public function logValues(): array
    {
        $payment = $this->settlementPayment();

        return $this->withoutEmpty([
            'received' => $payment?->amount,
            'money_account' => $payment?->logValues()['money_account'] ?? null,
            'amount' => $this->amount,
            'due_date' => $this->due_date?->toDateString(),
        ]);
    }
}
