<?php

namespace App\Enums;

/**
 * What one tap on Save did.
 */
enum OperationType: string
{
    case MoneyEntry = 'money_entry';
    case Purchase = 'purchase';
    case UnitCost = 'unit_cost';
    case SupplierPayment = 'supplier_payment';
    case CngSale = 'cng_sale';
    case CustomerPayment = 'customer_payment';
    case ContractChange = 'contract_change';
    case PartSale = 'part_sale';
    case PartSaleWaiver = 'part_sale_waiver';
    case PartReturn = 'part_return';
    case PartAdjustment = 'part_adjustment';
    case SupplierReturn = 'supplier_return';
    case Expense = 'expense';
    case ExpensePayment = 'expense_payment';
    case StaffAdvance = 'staff_advance';
    case Lending = 'lending';
    case LendingCollection = 'lending_collection';
    case Loan = 'loan';
    case LoanEntry = 'loan_entry';
    case LoanPlan = 'loan_plan';
    case Correction = 'correction';
    case Deletion = 'deletion';
    case DayClose = 'day_close';
    case DayReopen = 'day_reopen';
}
