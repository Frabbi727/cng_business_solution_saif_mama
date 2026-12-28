<?php

namespace App\Enums;

/**
 * What can happen on a loan.
 */
enum LoanEntryType: string
{
    case Taken = 'taken';
    /** What was still owed on a loan from before the app. */
    case Owed = 'owed';
    case Repaid = 'repaid';
    /** Interest the lender added to what is owed. */
    case Interest = 'interest';
    /** What the lender let go. No money moves. */
    case Waived = 'waived';

    public function label(): string
    {
        return __($this->labelKey());
    }

    public function labelKey(): string
    {
        return 'enums.loan_entry_type.'.$this->value;
    }

    public function movesMoney(): bool
    {
        return $this === self::Taken || $this === self::Repaid;
    }
}
