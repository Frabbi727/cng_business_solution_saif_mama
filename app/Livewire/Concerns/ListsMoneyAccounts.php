<?php

namespace App\Livewire\Concerns;

use App\Models\MoneyAccount;
use App\Support\Money;
use Illuminate\Support\Facades\Gate;

/**
 * The money accounts to choose from. Only the owner sees what is in them.
 */
trait ListsMoneyAccounts
{
    /**
     * @param  iterable<int>  $alsoShown  accounts already used, which may be switched off by now
     * @return array<int, string>
     */
    protected function moneyAccounts(iterable $alsoShown = []): array
    {
        $accounts = MoneyAccount::query()->where('is_active', true)->orWhereIn('id', [...$alsoShown])->orderBy('id')->get();

        if (Gate::denies('owner')) {
            return $accounts->pluck('name', 'id')->all();
        }

        $balances = MoneyAccount::balances($accounts);

        return $accounts->mapWithKeys(fn (MoneyAccount $account): array => [$account->id => $account->name.' ('.Money::format($balances[$account->id]).')'])->all();
    }
}
