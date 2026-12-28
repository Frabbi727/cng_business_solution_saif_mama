<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

/**
 * The reports of the owner, and the pages for an accountant. The value is the address of the page.
 */
enum Report: string
{
    case Profit = 'profit';
    case Cash = 'cash';
    case Baki = 'baki';
    case Dena = 'dena';
    case CngStock = 'cng-stock';
    case PartsStock = 'parts-stock';
    case Expenses = 'expenses';
    case CngProfit = 'cng-profit';
    case KistiCollection = 'kisti-collection';
    case KistiContracts = 'kisti-contracts';
    case LoansOwed = 'loans-owed';
    case LoanPayments = 'loan-payments';
    case LoanInterest = 'loan-interest';
    case MoneyLent = 'money-lent';
    case MoneyBack = 'money-back';
    case LendingInterest = 'lending-interest';
    case TrialBalance = 'trial-balance';
    case BalanceSheet = 'balance-sheet';
    case Journal = 'journal';

    public function labelKey(): string
    {
        return 'menu.'.str_replace('-', '_', 'reports_'.$this->value);
    }

    public function label(): string
    {
        return __($this->labelKey());
    }

    /**
     * Baki, dena, stock, loans and money lent are always as they are now.
     */
    public function isAboutNow(): bool
    {
        return in_array($this, [self::Baki, self::Dena, self::CngStock, self::PartsStock, self::MoneyLent, self::LoansOwed], true);
    }

    /**
     * The days the report is about, for a heading.
     */
    public function days(CarbonImmutable $from, CarbonImmutable $to): string
    {
        return ($this->isAboutNow() || $this->isUpToLastDay() ? '' : $from->format('d/m/Y').' - ').$to->format('d/m/Y');
    }

    /**
     * Counts everything up to the last day, not only what happened between the days.
     */
    public function isUpToLastDay(): bool
    {
        return $this === self::BalanceSheet;
    }
}
