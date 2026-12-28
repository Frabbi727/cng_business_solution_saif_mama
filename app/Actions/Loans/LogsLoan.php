<?php

namespace App\Actions\Loans;

use App\Models\Loan;
use App\Models\LoanPlan;

/**
 * The words of a loan and its plan in the activity log.
 */
trait LogsLoan
{
    /**
     * @return array<string, string>
     */
    private function loanValues(Loan $loan): array
    {
        return array_filter([
            'name' => $loan->name, 'lender' => $loan->lender, 'loan_kind' => $loan->kind->value, 'date' => $loan->date->toDateString(),
            'approved_amount' => $loan->approved_amount, 'interest_rate' => $loan->interest_rate, 'reference' => $loan->reference,
            'end_date' => $loan->end_date?->toDateString(), 'note' => $loan->note,
        ], fn (?string $value): bool => $value !== null);
    }

    /**
     * @return array<string, string>
     */
    private function planValues(?LoanPlan $plan): array
    {
        return $plan === null ? [] : array_filter([
            'principal' => $plan->principal, 'installments' => (string) $plan->installments, 'installment_amount' => $plan->installment_amount, 'every_months' => (string) $plan->every_months,
            'first_due_date' => $plan->first_due_date->toDateString(), 'interest_rate' => $plan->interest_rate,
        ], fn (?string $value): bool => $value !== null);
    }
}
