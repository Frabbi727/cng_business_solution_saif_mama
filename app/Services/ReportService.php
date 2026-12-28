<?php

namespace App\Services;

use App\Enums\AccountCode;
use App\Enums\AccountType;
use App\Enums\Division;
use App\Enums\MoneyEntryType;
use App\Ledger\Document;
use App\Models\Account;
use App\Models\CngUnitCost;
use App\Models\Contract;
use App\Models\ContractAdjustment;
use App\Models\ContractReturn;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Expense;
use App\Models\ExpensePayment;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Lending;
use App\Models\LendingCollection;
use App\Models\LoanEntry;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Models\PartReturn;
use App\Models\PartSale;
use App\Models\PartSaleWaiver;
use App\Models\Purchase;
use App\Models\Staff;
use App\Models\StaffAdvance;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierReturn;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

/**
 * Every total the owner sees comes from here, and from the books.
 */
class ReportService
{
    public function __construct(private LedgerService $ledger) {}

    /**
     * What came into and went out of a money account, first and last day included.
     *
     * Each row has date, debit (in), credit (out) and balance, the running balance after it.
     *
     * @return array{opening: string, in: string, out: string, closing: string, rows: Builder<JournalLine>}
     */
    public function statement(MoneyAccount $account, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $opening = $this->ledger->balance($account->account, $from->subDay());
        $lines = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $account->account_id)
            ->whereBetween('journal_entries.date', [$from->toDateString(), $to->toDateString()])
            ->whereHas('entry', fn (Builder $entry) => $entry->live());

        $sums = (clone $lines)->toBase()->selectRaw('coalesce(sum(debit), 0)::text as money_in, coalesce(sum(credit), 0)::text as money_out')->first();
        $in = Money::add($sums->money_in, '0');
        $out = Money::add($sums->money_out, '0');

        $lines->select('journal_lines.*', 'journal_entries.date')->selectRaw(
            '(?::numeric + sum(debit - credit) over (order by journal_entries.date, journal_lines.id))::numeric(14,2) as balance',
            [$opening],
        );

        return [
            'opening' => $opening,
            'in' => $in,
            'out' => $out,
            'closing' => Money::sub(Money::add($opening, $in), $out),
            'rows' => JournalLine::query()->fromSub($lines, 'journal_lines')
                ->withCasts(['date' => 'immutable_date'])
                ->with(['entry.source' => $this->loadSources(...)]),
        ];
    }

    /**
     * Everything that came into or went out of any money account on a day, newest first, without the day close itself.
     *
     * @return Collection<int, JournalLine>
     */
    public function movementsOn(CarbonImmutable $day): Collection
    {
        return JournalLine::query()
            ->whereIn('account_id', MoneyAccount::query()->select('account_id'))
            ->whereHas('entry', fn (Builder $entry) => $entry->live()->where('date', $day->toDateString())->where('event', '<>', 'day_close'))
            ->with(['account', 'entry.source' => $this->loadSources(...)])
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Sales as billed, money received and paid, expenses and profit, first and last day included.
     * Moving money between own accounts and the differences of a cash count are neither received nor paid.
     *
     * @return array{sales: string, part_sales: string, in: string, out: string, expenses: string, profit: string}
     */
    public function totals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = [$from->toDateString(), $to->toDateString()];
        $moves = JournalLine::query()->whereIn('account_id', MoneyAccount::query()->select('account_id'))
            ->whereHas('entry', fn (Builder $entry) => $entry->live()->whereBetween('date', $days)->where('event', '<>', 'day_close')
                ->whereNot(fn (Builder $entry) => $entry->where('source_type', (new MoneyEntry)->getMorphClass())
                    ->whereIn('source_id', MoneyEntry::query()->where('type', MoneyEntryType::Transfer)->select('id'))))
            ->toBase()->selectRaw('coalesce(sum(debit), 0)::text as money_in, coalesce(sum(credit), 0)::text as money_out')->first();
        $books = $this->profitLines($from, $to)
            ->selectRaw("coalesce(sum(credit - debit), 0)::text as profit, coalesce(sum(debit - credit) filter (where {$this->isExpense()}), 0)::text as expenses")->first();

        return array_map(fn (?string $amount): string => Money::add((string) $amount, '0'), [
            'sales' => Contract::query()->standing()->whereBetween('date', $days)->selectRaw('coalesce(sum(sale_price - discount_amount), 0)::text as total')->value('total'),
            'part_sales' => PartSale::query()->standing()->whereBetween('date', $days)->selectRaw('coalesce(sum(total), 0)::text as total')->value('total'),
            'in' => $moves->money_in, 'out' => $moves->money_out, 'expenses' => $books->expenses, 'profit' => $books->profit,
        ]);
    }

    /**
     * Sales as billed on every day, also the days without any.
     *
     * @return array<string, array{cng: string, parts: string}> by day, such as 2026-12-31
     */
    public function salesByDay(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $byDay = fn (string $model, string $amount): array => $model::query()->standing()->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->toBase()->groupBy('date')->selectRaw("date::text as day, sum({$amount})::text as total")->pluck('total', 'day')->all();
        [$cng, $parts, $days] = [$byDay(Contract::class, 'sale_price - discount_amount'), $byDay(PartSale::class, 'total'), []];

        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $key = $day->toDateString();
            $days[$key] = ['cng' => Money::add($cng[$key] ?? '0', '0'), 'parts' => Money::add($parts[$key] ?? '0', '0')];
        }

        return $days;
    }

    /**
     * The products sold for the most money.
     *
     * @return SupportCollection<int, object{part_id: int, qty: string, amount: string, profit: string}>
     */
    public function topProducts(CarbonImmutable $from, CarbonImmutable $to, int $most = 5): SupportCollection
    {
        return DB::table('part_sale_items')->join('part_sales', 'part_sales.id', '=', 'part_sale_id')->whereNull('cancelled_at')
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])->groupBy('part_id')->orderByRaw('sum(line_total) desc, part_id')->limit($most)
            ->selectRaw('part_id, sum(qty)::text as qty, sum(line_total)::text as amount, sum(line_total - cost_total)::text as profit')->get();
    }

    /**
     * The customers billed for the most, CNG and Mobil together. A sale without a customer is nobody's.
     *
     * @return SupportCollection<int, object{id: int, amount: string}>
     */
    public function topCustomers(CarbonImmutable $from, CarbonImmutable $to, int $most = 5): SupportCollection
    {
        $bills = fn (string $table, string $amount): QueryBuilder => DB::table($table)->whereNull('cancelled_at')->whereNotNull('customer_id')
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])->selectRaw("customer_id, {$amount} as amount");

        return DB::query()->fromSub($bills('contracts', 'sale_price - discount_amount')->unionAll($bills('part_sales', 'total')), 'bills')
            ->groupBy('customer_id')->orderByRaw('sum(amount) desc, customer_id')->limit($most)->selectRaw('customer_id as id, sum(amount)::text as amount')->get();
    }

    /**
     * The suppliers bought from for the most, without transport and other costs.
     *
     * @return SupportCollection<int, object{id: int, amount: string}>
     */
    public function topSuppliers(CarbonImmutable $from, CarbonImmutable $to, int $most = 5): SupportCollection
    {
        return DB::table('purchases')->whereNull('cancelled_at')->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('supplier_id')->orderByRaw('sum(goods_total) desc, supplier_id')->limit($most)->selectRaw('supplier_id as id, sum(goods_total)::text as amount')->get();
    }

    /**
     * Profit of each division and of the whole shop, first and last day included. Costs and losses are below zero.
     *
     * @return array{cng: array{rows: list<array{code: string, name: string, amount: string}>, total: string}, parts: array{rows: list<array{code: string, name: string, amount: string}>, total: string}, common: array{rows: list<array{code: string, name: string, amount: string}>, total: string}, total: string}
     */
    public function profit(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $lines = $this->profitLines($from, $to)->groupBy('division', 'accounts.id')->havingRaw('sum(credit - debit) <> 0')->orderBy('code')
            ->selectRaw('division, code, name, sum(credit - debit)::text as amount')->get()->groupBy('division');
        $report = [];

        foreach (Division::cases() as $division) {
            $rows = $lines->get($division->value, collect())
                ->map(fn (object $row): array => ['code' => $row->code, 'name' => (new Account(['code' => $row->code, 'name' => $row->name]))->label(), 'amount' => $row->amount])->all();
            $report[$division->value] = ['rows' => $rows, 'total' => Money::sum(array_column($rows, 'amount'))];
        }

        return [...$report, 'total' => Money::sum(array_column($report, 'total'))];
    }

    /**
     * Real profit of every month in which something happened, newest first.
     *
     * @return array<string, string> by month, such as 2026-12
     */
    public function profitByMonth(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->profitLines($from, $to)->groupByRaw('1')->orderByDesc('month')
            ->selectRaw("to_char(date, 'YYYY-MM') as month, sum(credit - debit)::text as amount")->pluck('amount', 'month')->all();
    }

    /**
     * Real profit of a month so far, and what the whole shop costs a day: its common expenses divided over the days of the month.
     * A cash count difference is in the profit, but it is not an expense.
     *
     * @return array{profit: string, daily_cost: string}
     */
    public function monthSummary(CarbonImmutable $month): array
    {
        $sums = $this->profitLines($month->startOfMonth(), $month->endOfMonth())
            ->selectRaw("coalesce(sum(credit - debit), 0)::text as profit, coalesce(sum(debit - credit) filter (where division = ? and {$this->isExpense()}), 0)::text as common", [Division::Common->value])->first();

        return ['profit' => Money::add($sums->profit, '0'), 'daily_cost' => Money::share($sums->common, '1', (string) $month->daysInMonth)];
    }

    /**
     * Expenses by name, with what they were for.
     *
     * @return list<array{name: string, cng: string, parts: string, common: string, total: string}>
     */
    public function expensesByName(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $of = fn (Division $division): string => "coalesce(sum(debit - credit) filter (where division = '{$division->value}'), 0)::text as {$division->value}";

        return $this->profitLines($from, $to)->whereRaw($this->isExpense())
            ->groupBy('accounts.id')->havingRaw('sum(debit - credit) <> 0')->orderBy('accounts.name')
            ->selectRaw('accounts.code, accounts.name, '.implode(', ', array_map($of, Division::cases())).', sum(debit - credit)::text as total')->get()
            ->map(fn (object $row): array => ['name' => (new Account(['code' => $row->code, 'name' => $row->name]))->label(), 'cng' => Money::add($row->cng, '0'), 'parts' => Money::add($row->parts, '0'), 'common' => Money::add($row->common, '0'), 'total' => $row->total])->all();
    }

    /**
     * What each contract sold on these days has earned so far, from the entries of the sale and of everything that happened to it later.
     *
     * @return array<int, array{sale: string, cost: string, interest: string, other: string, loss: string, profit: string}> by contract id
     */
    public function contractProfits(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $contracts = fn (): QueryBuilder => DB::table('contracts')->whereNull('cancelled_at')->whereBetween('date', [$from->toDateString(), $to->toDateString()])->select('id');
        $sources = $contracts()->select(DB::raw("'".(new Contract)->getMorphClass()."' as source_type, id as source_id, id as contract_id"));

        foreach ([CustomerPayment::class, ContractAdjustment::class, ContractReturn::class] as $class) {
            $event = new $class;
            $sources->unionAll(DB::table($event->getTable())->whereIn('contract_id', $contracts())->selectRaw("'{$event->getMorphClass()}', id, contract_id"));
        }

        $of = fn (string $name, AccountCode ...$codes): string => 'coalesce(sum(credit - debit) filter (where code in ('.implode(', ', array_map(fn (AccountCode $code): string => "'{$code->value}'", $codes)).")), 0)::numeric(14, 2)::text as {$name}";

        return DB::query()->fromSub($sources, 'sources')
            ->join('journal_entries', fn ($join) => $join->on('journal_entries.source_type', '=', 'sources.source_type')->on('journal_entries.source_id', '=', 'sources.source_id'))
            ->join('journal_lines', 'journal_entry_id', '=', 'journal_entries.id')->join('accounts', 'accounts.id', '=', 'account_id')
            ->whereIn('type', [AccountType::Income->value, AccountType::Expense->value])->groupBy('contract_id')
            ->selectRaw(implode(', ', [
                'contract_id', $of('sale', AccountCode::CngSales, AccountCode::DiscountGiven), $of('cost', AccountCode::CngCost), $of('interest', AccountCode::InterestIncome),
                $of('other', AccountCode::OtherIncome), $of('loss', AccountCode::SettlementLoss), 'sum(credit - debit)::numeric(14, 2)::text as profit',
            ]))->get()->mapWithKeys(fn (object $row): array => [$row->contract_id => collect((array) $row)->except('contract_id')->all()])->all();
    }

    /**
     * Every account that had money before the days or was used on them, by code. Above zero is a debit balance.
     * Corrected entries and what took them back both count, the same as in the journal.
     *
     * @return SupportCollection<int, array{code: string, name: string, opening: string, debit: string, credit: string, closing: string}>
     */
    public function trialBalance(CarbonImmutable $from, CarbonImmutable $to): SupportCollection
    {
        $first = $from->toDateString();

        return DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_id')->join('accounts', 'accounts.id', '=', 'account_id')
            ->where('date', '<=', $to->toDateString())->groupBy('accounts.id')
            ->havingRaw('coalesce(sum(debit - credit) filter (where date < ?), 0) <> 0 or count(*) filter (where date >= ?) > 0', [$first, $first])->orderBy('code')
            ->selectRaw('code, name, coalesce(sum(debit - credit) filter (where date < ?), 0)::numeric(16, 2)::text as opening, coalesce(sum(debit) filter (where date >= ?), 0)::numeric(16, 2)::text as debit, coalesce(sum(credit) filter (where date >= ?), 0)::numeric(16, 2)::text as credit, sum(debit - credit)::numeric(16, 2)::text as closing', [$first, $first, $first])->get()
            ->map(fn (object $row): array => [...(array) $row, 'name' => (new Account(['code' => $row->code, 'name' => $row->name]))->label()]);
    }

    /**
     * Every account that is not empty at the end of a day. Above zero is a debit balance.
     *
     * @return SupportCollection<int, array{code: string, name: string, type: AccountType, balance: string}>
     */
    public function accountBalances(CarbonImmutable $day): SupportCollection
    {
        return DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_id')->join('accounts', 'accounts.id', '=', 'account_id')
            ->where('date', '<=', $day->toDateString())->groupBy('accounts.id')->havingRaw('sum(debit - credit) <> 0')->orderBy('code')
            ->selectRaw('code, name, type, sum(debit - credit)::text as balance')->get()
            ->map(fn (object $row): array => ['code' => $row->code, 'name' => (new Account(['code' => $row->code, 'name' => $row->name]))->label(), 'type' => AccountType::from($row->type), 'balance' => $row->balance]);
    }

    /**
     * Every line of the books in the order it was written, by day. Corrected entries and what took them back are both there.
     *
     * @return Builder<JournalLine>
     */
    public function journal(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return JournalLine::query()->select('journal_lines.*')->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_id')
            ->whereBetween('journal_entries.date', [$from->toDateString(), $to->toDateString()])
            ->with(['account', 'entry.source' => $this->loadSources(...)])->orderBy('journal_entries.date')->orderBy('journal_entry_id')->orderBy('journal_lines.id');
    }

    /**
     * What counts as an expense: the names the owner made, and the interest on loans.
     */
    private function isExpense(): string
    {
        return "(account_id in (select account_id from expense_categories) or code = '".AccountCode::LoanInterest->value."')";
    }

    private function profitLines(CarbonImmutable $from, CarbonImmutable $to): QueryBuilder
    {
        return DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_id')->join('accounts', 'accounts.id', '=', 'account_id')
            ->whereIn('type', [AccountType::Income->value, AccountType::Expense->value])->whereBetween('date', [$from->toDateString(), $to->toDateString()]);
    }

    /**
     * Load what each kind of document needs to describe itself.
     */
    private function loadSources(MorphTo $source): void
    {
        $source->morphWith([
            MoneyEntry::class => ['moneyAccount', 'toMoneyAccount'],
            Purchase::class => ['supplier'],
            CngUnitCost::class => ['unit'],
            SupplierPayment::class => ['supplier'],
            SupplierReturn::class => ['supplier'],
            Contract::class => ['customer', 'unit'],
            PartSale::class => ['customer'],
            CustomerPayment::class => ['contract.customer', 'partSale.customer'],
            Expense::class => ['category', 'staff'],
            ExpensePayment::class => ['expense.category', 'expense.staff'],
            StaffAdvance::class => ['staff'],
            Lending::class => ['borrower'],
            LendingCollection::class => ['lending.borrower'],
            LoanEntry::class => ['loan'],
            PartReturn::class => ['partSale.customer'],
            PartSaleWaiver::class => ['partSale.customer'],
            ContractReturn::class => ['contract.customer'],
        ]);
    }

    /**
     * Everything with one customer or supplier that still counts, newest first, with the balance after each.
     *
     * @return LengthAwarePaginator<int, object{date: string, added: string, taken: string, balance: string, source: Model&Document}>
     */
    public function partyHistory(Customer|Supplier|Staff $person): LengthAwarePaginator
    {
        [$column, $code, $added, $taken] = match (true) {
            $person instanceof Customer => ['customer_id', AccountCode::CustomerBaki, 'debit', 'credit'],
            $person instanceof Supplier => ['supplier_id', AccountCode::SupplierDena, 'credit', 'debit'],
            $person instanceof Staff => ['staff_id', AccountCode::StaffAdvance, 'debit', 'credit'],
        };
        $entries = JournalEntry::query()->live()->toBase()
            ->join('journal_lines', 'journal_lines.journal_entry_id', '=', 'journal_entries.id')
            ->where($column, $person->id)->where('account_id', Account::fixed($code)->id)
            ->groupBy('journal_entries.id')
            ->selectRaw("journal_entries.id, date::text as date, source_type, source_id, sum({$added})::text as added, sum({$taken})::text as taken, sum(sum({$added} - {$taken})) over (order by date, journal_entries.id)::text as balance");
        $page = DB::query()->fromSub($entries, 'history')->orderByDesc('date')->orderByDesc('id')->paginate(25);
        $sources = $this->sourcesOf($page->getCollection());

        return $page->through(function (object $row) use ($sources): object {
            $row->source = $sources[$row->source_type][$row->source_id];

            return $row;
        });
    }

    /**
     * @param  SupportCollection<int, object>  $rows
     * @return array<string, array<int, Model&Document>> by type and id
     */
    private function sourcesOf(SupportCollection $rows): array
    {
        return $rows->groupBy('source_type')
            ->map(fn (SupportCollection $rows, string $type): array => Relation::getMorphedModel($type)::query()->with(Relation::getMorphedModel($type)::entryRelations())->findMany($rows->pluck('source_id'))->keyBy('id')->all())
            ->all();
    }
}
