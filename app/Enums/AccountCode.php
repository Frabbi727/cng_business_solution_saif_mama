<?php

namespace App\Enums;

/**
 * The accounts that always exist. Money accounts (1000 to 1099) and expense categories (6000 to 6899) are added by the owner.
 */
enum AccountCode: string
{
    case CustomerBaki = '1100';
    case CngStock = '1200';
    case PartsStock = '1210';
    case StaffAdvance = '1300';
    case SecurityDeposit = '1310';
    case MoneyLent = '1400';
    case SupplierDena = '2000';
    case UnearnedInterest = '2100';
    case UnpaidBills = '2200';
    case LoansTaken = '2300';
    case OwnerCapital = '3000';
    case OwnerDrawings = '3100';
    case CngSales = '4000';
    case PartsSales = '4010';
    case DiscountGiven = '4090';
    case InterestIncome = '4100';
    case ExtraCharges = '4110';
    case LendingInterest = '4120';
    case OtherIncome = '4200';
    case CngCost = '5000';
    case PartsCost = '5010';
    case SettlementLoss = '6900';
    case StockLoss = '6910';
    case CashShortOver = '6920';
    case LoanInterest = '6930';

    public function type(): AccountType
    {
        return match ($this->value[0]) {
            '1' => AccountType::Asset,
            '2' => AccountType::Liability,
            '3' => AccountType::Equity,
            '4' => AccountType::Income,
            default => AccountType::Expense,
        };
    }
}
