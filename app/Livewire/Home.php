<?php

namespace App\Livewire;

use App\Enums\AccountCode;
use App\Models\Account;
use App\Models\AccountCheck;
use App\Models\Contract;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\RecurringExpense;
use App\Services\AccountsChecker;
use App\Services\ContractCalculator;
use App\Services\LedgerService;
use App\Services\ReportService;
use App\Support\Menu;
use App\Support\Month;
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

    public function render(ContractCalculator $calculator, LedgerService $ledger, ReportService $reports): View
    {
        $isOwner = Gate::allows('owner');
        $toCollect = $calculator->toCollect();
        $shown = array_slice($toCollect, 0, 10, true);
        $lastCheck = $isOwner ? AccountCheck::query()->latest('id')->first() : null;

        return view('livewire.home', [
            'menu' => Menu::for(Auth::user()),
            'problems' => $lastCheck?->sentences() ?? [],
            'accounts' => $isOwner ? MoneyAccount::inUse()->with('account')->orderBy('id')->get() : collect(),
            'toCollect' => $shown,
            'toCollectCount' => count($toCollect),
            'contracts' => Contract::query()->with('customer')->findMany(array_keys($shown))->keyBy('id'),
            'day' => $isOwner ? $reports->dayTotals(today()->toImmutable()) : null,
            'month' => $isOwner ? $reports->monthSummary(Month::current()) : null,
            'baki' => $isOwner ? $ledger->balance(Account::fixed(AccountCode::CustomerBaki)) : null,
            'dena' => $isOwner ? $ledger->balance(Account::fixed(AccountCode::SupplierDena)) : null,
            'missing' => $isOwner ? RecurringExpense::query()->missingIn(Month::current())->orderBy('day_of_month')->orderBy('id')->get() : collect(),
            'lowStock' => $isOwner ? Part::query()->low()->where('is_active', true)->with(['brand', 'unit'])->orderBy('name')->orderBy('id')->limit(10)->get() : collect(),
            'partsBelowCost' => $isOwner ? PartSale::query()->standing()->with('customer')->where('date', '>', today()->subDays(30)->toDateString())
                ->whereHas('items', fn ($items) => $items->whereColumn('line_total', '<', 'cost_total'))->orderByDesc('date')->orderByDesc('id')->limit(5)->get() : collect(),
            'belowCost' => $isOwner ? Contract::query()->standing()->with('customer')->where('date', '>', today()->subDays(30)->toDateString())
                ->whereRaw('sale_price - discount_amount < unit_cost')->orderByDesc('date')->orderByDesc('id')->limit(5)->get() : collect(),
        ])->title(__('menu.home'));
    }
}
