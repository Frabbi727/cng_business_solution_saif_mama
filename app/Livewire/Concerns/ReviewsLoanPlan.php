<?php

namespace App\Livewire\Concerns;

use App\Models\LoanPlan;
use App\Support\LoanSchedule;
use App\Support\Money;

/**
 * Shows the installments of a loan before they are saved.
 */
trait ReviewsLoanPlan
{
    /**
     * @return array<int, string>
     */
    private function everyOptions(): array
    {
        return collect(LoanSchedule::EVERY)->mapWithKeys(fn (int $months): array => [$months => __('loans.every.'.$months)])->all();
    }

    /**
     * @param  array<string, mixed>|null  $plan  from validate()
     * @return array{facts: list<array{label: string, value: string}>, sums: list<array{label: string, value: string, tone: string}>}
     */
    private function planInRows(?array $plan): array
    {
        if ($plan === null) {
            return ['facts' => [], 'sums' => []];
        }

        $rows = (new LoanPlan($plan))->rows();
        $day = fn (array $row): string => implode('/', array_reverse(explode('-', $row['due_date'])));

        return [
            'facts' => [
                ['label' => __('loans.installments'), 'value' => count($rows).' × '.Money::format($rows[0]['amount'])],
                ['label' => __('loans.first_due_date'), 'value' => $day($rows[0])],
                ...(count($rows) === 1 ? [] : [['label' => __('loans.last_due_date'), 'value' => $day(array_last($rows))]]),
                ...(array_last($rows)['amount'] === $rows[0]['amount'] ? [] : [['label' => __('loans.last_installment'), 'value' => Money::format(array_last($rows)['amount'])]]),
            ],
            'sums' => [['label' => __('loans.plan_interest'), 'value' => Money::format(Money::sum(array_column($rows, 'interest'))), 'tone' => '']],
        ];
    }
}
