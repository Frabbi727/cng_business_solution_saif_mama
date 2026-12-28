<?php

namespace App\Livewire;

use App\Enums\AccountCode;
use App\Enums\HomePeriod;
use App\Models\Account;
use App\Models\AccountCheck;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\RecurringExpense;
use App\Models\Supplier;
use App\Services\AccountsChecker;
use App\Services\ContractCalculator;
use App\Services\LedgerService;
use App\Services\LendingCalculator;
use App\Services\LoanCalculator;
use App\Services\ReportService;
use App\Support\Menu;
use App\Support\Money;
use App\Support\Month;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;

class Home extends Component
{
    #[Url]
    public string $period = 'today';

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

    public function render(ContractCalculator $calculator, LedgerService $ledger, ReportService $reports, LendingCalculator $lendings, LoanCalculator $loans): View
    {
        $isOwner = Gate::allows('owner');
        $accounts = $isOwner ? MoneyAccount::inUse()->with('account')->orderBy('id')->get()->map(fn (MoneyAccount $account): array => ['account' => $account, 'balance' => $account->balance()]) : collect();
        $toCollect = $calculator->toCollect();
        $shown = array_slice($toCollect, 0, 10, true);
        $lastCheck = $isOwner ? AccountCheck::query()->latest('id')->first() : null;

        return view('livewire.home', [
            'menu' => Menu::for(Auth::user()),
            'problems' => $lastCheck?->sentences() ?? [],
            'isOwner' => $isOwner,
            'accounts' => $accounts,
            'inHand' => Money::sum($accounts->pluck('balance')),
            'summary' => $isOwner ? $this->summary($reports, $ledger) : null,
            'toCollect' => $shown,
            'toCollectCount' => count($toCollect),
            'contracts' => Contract::query()->with('customer')->findMany(array_keys($shown))->keyBy('id'),
            'baki' => $isOwner ? $ledger->balance(Account::fixed(AccountCode::CustomerBaki)) : null,
            'dena' => $isOwner ? $ledger->balance(Account::fixed(AccountCode::SupplierDena)) : null,
            'loansOwed' => $isOwner ? $ledger->balance(Account::fixed(AccountCode::LoansTaken)) : null,
            'loansDue' => $isOwner ? $loans->dueNow() : collect(),
            'lent' => $isOwner ? $ledger->balance(Account::fixed(AccountCode::MoneyLent)) : null,
            'lentDue' => $isOwner ? $lendings->dueBack() : collect(),
            'missing' => $isOwner ? RecurringExpense::query()->missingIn(Month::current())->orderBy('day_of_month')->orderBy('id')->get() : collect(),
            'lowStock' => $isOwner ? Part::query()->low()->where('is_active', true)->with(['brand', 'unit'])->orderBy('name')->orderBy('id')->limit(10)->get() : collect(),
            'lowCount' => $isOwner ? Part::query()->low()->where('is_active', true)->count() : 0,
            'partsBelowCost' => $isOwner ? PartSale::query()->standing()->with('customer')->where('date', '>', today()->subDays(30)->toDateString())
                ->whereHas('items', fn ($items) => $items->whereColumn('line_total', '<', 'cost_total'))->orderByDesc('date')->orderByDesc('id')->limit(5)->get() : collect(),
            'belowCost' => $isOwner ? Contract::query()->standing()->with('customer')->where('date', '>', today()->subDays(30)->toDateString())
                ->whereRaw('sale_price - discount_amount < unit_cost')->orderByDesc('date')->orderByDesc('id')->limit(5)->get() : collect(),
        ])->title(__('menu.home'));
    }

    /**
     * How the shop did in the chosen period, beside the same days before.
     *
     * @return array<string, mixed>
     */
    private function summary(ReportService $reports, LedgerService $ledger): array
    {
        $period = HomePeriod::tryFrom($this->period) ?? HomePeriod::Today;
        $days = $period->days();
        [$now, $before] = [$reports->totals(...$days), $reports->totals(...$period->before())];
        $now['all_sales'] = Money::add($now['sales'], $now['part_sales']);
        $before['all_sales'] = Money::add($before['sales'], $before['part_sales']);
        [$products, $customers, $suppliers] = [$reports->topProducts(...$days), $reports->topCustomers(...$days), $reports->topSuppliers(...$days)];

        return [
            'period' => $period, 'days' => $days, 'now' => $now, 'before' => $before,
            'dailyCost' => $period === HomePeriod::Month ? $reports->monthSummary(Month::current())['daily_cost'] : null,
            'chart' => $period === HomePeriod::Year ? $this->profits($reports, $days) : $this->sales($reports, $period === HomePeriod::Today ? [$days[1]->subDays(6), $days[1]] : $days),
            'products' => $products, 'parts' => Part::query()->with(['brand', 'unit'])->findMany($products->pluck('part_id'))->keyBy('id'),
            'customers' => $customers, 'customerNames' => Customer::query()->findMany($customers->pluck('id'))->pluck('name', 'id'),
            'customerBaki' => $ledger->customerBalances($customers->pluck('id')->all()),
            'suppliers' => $suppliers, 'supplierNames' => Supplier::query()->findMany($suppliers->pluck('id'))->pluck('name', 'id'),
            'supplierDena' => $ledger->supplierBalances($suppliers->pluck('id')->all()),
        ];
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $days
     * @return array{title: string, series: array<string, string>, rows: list<array{label: string, short: string, values: array<string, string>}>}
     */
    private function sales(ReportService $reports, array $days): array
    {
        $rows = [];

        foreach ($reports->salesByDay(...$days) as $day => $values) {
            $date = CarbonImmutable::parse($day);
            $rows[] = ['label' => $date->format('d/m/Y'), 'short' => $date->format('j'), 'values' => $values];
        }

        return ['title' => __('home.sales_by_day'), 'series' => ['cng' => __('menu.cng'), 'parts' => __('menu.parts')], 'rows' => $rows];
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $days
     * @return array{title: string, series: array<string, string>, rows: list<array{label: string, short: string, values: array<string, string>}>}
     */
    private function profits(ReportService $reports, array $days): array
    {
        $profits = $reports->profitByMonth(...$days);
        $rows = [];

        for ($month = $days[0]; $month->lessThanOrEqualTo($days[1]); $month = $month->addMonth()) {
            $rows[] = ['label' => $month->format('m/Y'), 'short' => $month->format('n'), 'values' => ['profit' => Money::add($profits[$month->format('Y-m')] ?? '0', '0')]];
        }

        return ['title' => __('home.profit_by_month'), 'series' => ['profit' => __('home.profit')], 'rows' => $rows];
    }
}
