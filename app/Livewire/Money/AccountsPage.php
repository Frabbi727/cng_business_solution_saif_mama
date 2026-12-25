<?php

namespace App\Livewire\Money;

use App\Actions\Money\SetMoneyAccountActive;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\MoneyAccount;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class AccountsPage extends Component
{
    use ConfirmsActions, OwnerOnly;

    public function askToToggle(int $id): void
    {
        $account = MoneyAccount::query()->findOrFail($id);
        $this->askToConfirm(
            __($account->is_active ? 'settings.confirm_switch_off' : 'settings.confirm_switch_on', ['name' => $account->name]),
            'setActive',
            [$id, ! $account->is_active],
        );
    }

    protected function setActive(int $id, bool $active): void
    {
        app(SetMoneyAccountActive::class)->handle($id, $active);
        $this->notify(__('settings.saved'));
    }

    public function render(): View
    {
        $accounts = MoneyAccount::query()->with('account')->orderByDesc('is_active')->orderBy('id')->get()
            ->map(fn (MoneyAccount $account): array => ['account' => $account, 'balance' => $account->balance()]);

        return view('livewire.money.accounts-page', [
            'accounts' => $accounts,
            'total' => Money::sum($accounts->pluck('balance')),
        ])->title(__('menu.money_accounts'));
    }
}
