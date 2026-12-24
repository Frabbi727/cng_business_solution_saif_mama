<?php

namespace App\Enums;

enum MoneyEntryType: string
{
    case OwnerOut = 'owner_out';
    case OwnerIn = 'owner_in';
    case Transfer = 'transfer';
    case DepositPaid = 'deposit_paid';
    case DepositBack = 'deposit_back';
    case OtherIncome = 'other_income';

    public function label(): string
    {
        return __($this->labelKey());
    }

    public function labelKey(): string
    {
        return 'enums.money_entry_type.'.$this->value;
    }

    /**
     * The question asked before saving an entry of this type.
     */
    public function confirmKey(): string
    {
        return 'money.confirm_'.$this->value;
    }

    /**
     * Whether money comes into the shop. A transfer does neither.
     */
    public function comesIn(): bool
    {
        return in_array($this, [self::OwnerIn, self::DepositBack, self::OtherIncome], true);
    }
}
