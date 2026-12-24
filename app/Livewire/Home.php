<?php

namespace App\Livewire;

use App\Models\AccountCheck;
use App\Models\MoneyAccount;
use App\Services\AccountsChecker;
use App\Support\Menu;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class Home extends Component
{
    /**
     * The shop computer is usually off at night, so the first owner visit of a day also runs the nightly check.
     */
    public function mount(AccountsChecker $checker): void
    {
        if (Gate::allows('owner') && AccountCheck::query()->where('created_at', '>=', today())->doesntExist()) {
            $checker->record();
        }
    }

    public function checkAgain(AccountsChecker $checker): void
    {
        Gate::authorize('owner');
        $checker->record();
    }

    public function render(): View
    {
        $isOwner = Gate::allows('owner');
        $lastCheck = $isOwner ? AccountCheck::query()->latest('id')->first() : null;

        return view('livewire.home', [
            'menu' => Menu::for(Auth::user()),
            'problems' => $lastCheck?->sentences() ?? [],
            'accounts' => $isOwner ? MoneyAccount::active()->with('account')->orderBy('id')->get() : collect(),
        ])->title(__('menu.home'));
    }
}
