<?php

namespace App\Enums;

enum AccountType: string
{
    case Asset = 'asset';
    case Liability = 'liability';
    case Equity = 'equity';
    case Income = 'income';
    case Expense = 'expense';

    /**
     * Assets and expenses grow on the debit side, the others on the credit side.
     */
    public function growsWithDebit(): bool
    {
        return $this === self::Asset || $this === self::Expense;
    }
}
