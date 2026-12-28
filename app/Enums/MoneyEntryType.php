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
     * Who or what is at the other end of the money account. A transfer has a second account there.
     */
    public function otherSide(): string
    {
        return match ($this) {
            self::OwnerIn, self::OwnerOut => __('money.the_owner'),
            self::DepositPaid, self::DepositBack => __('money.the_deposit'),
            self::OtherIncome, self::Transfer => $this->label(),
        };
    }

    /**
     * Whether money comes into the shop. A transfer does neither.
     */
    public function comesIn(): bool
    {
        return in_array($this, [self::OwnerIn, self::DepositBack, self::OtherIncome], true);
    }
}
