<?php

namespace App\Livewire\Concerns;

use App\Models\MoneyAccount;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Shows where money comes from, where it goes, and what is left, before it is saved. Pair with <x-review-dialog>.
 */
trait ReviewsMoney
{
    /**
     * @param  array{from: string, to: string, amount: string}  $route
     * @param  list<array{label: string, value: string, tone: string}>  $sums
     * @param  list<string>  $warnings
     * @return array<string, mixed> for askToReview()
     */
    private function moneyInRows(string $title, array $route, CarbonImmutable $date, ?string $note, array $sums, array $warnings): array
    {
        return [
            'title' => $title,
            'warnings' => $warnings,
            'route' => [...$route, 'amount' => Money::format($route['amount'])],
            'facts' => array_values(array_filter([
                ['label' => __('money.date'), 'value' => $date->format('d/m/Y')],
                $note === null ? null : ['label' => __('money.note'), 'value' => $note],
            ])),
            'items' => [],
            'sums' => $sums,
            'confirm' => __('money.save_now'),
        ];
    }

    /**
     * What is in each money account now, and after this.
     *
     * @param  array<int, string>  $changes  account id => amount, below zero when it goes out
     * @return list<array{label: string, value: string, tone: string}>
     */
    private function accountSums(array $changes): array
    {
        return MoneyAccount::query()->with('account')->findMany(array_keys($changes))->sortBy('id')
            ->flatMap(function (MoneyAccount $account) use ($changes): array {
                $now = $account->balance();
                $after = Money::add($now, $changes[$account->id]);

                return [
                    ['label' => __('money.account_now', ['name' => $account->name]), 'value' => Money::format($now), 'tone' => ''],
                    ['label' => __('money.account_after', ['name' => $account->name]), 'value' => Money::format($after), 'tone' => Money::compare($after, '0') < 0 ? 'due' : 'result'],
                ];
            })->values()->all();
    }
}
