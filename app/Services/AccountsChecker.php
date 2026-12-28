<?php

namespace App\Services;

use App\Enums\AccountCode;
use App\Enums\AccountType;
use App\Enums\UnitStatus;
use App\Ledger\EntryDraft;
use App\Ledger\HasEntries;
use App\Models\Account;
use App\Models\AccountCheck;
use App\Models\Borrower;
use App\Models\CngUnit;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\DayClose;
use App\Models\JournalEntry;
use App\Models\Lending;
use App\Models\Loan;
use App\Models\Operation;
use App\Models\Part;
use App\Models\Staff;
use App\Support\Money;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Checks that the books agree with themselves and with every document.
 */
class AccountsChecker
{
    private const CHUNK = 200;

    public function __construct(
        private LedgerService $ledger,
        private DayCloseService $days,
        private ContractCalculator $contracts,
        private PartSaleCalculator $partSales,
        private ExpenseCalculator $expenses,
        private LendingCalculator $lendings,
        private LoanCalculator $loans,
        private PartReplay $partReplay,
        private UnitReplay $unitReplay,
        private ContractReplay $contractReplay,
        private OperationRunner $operations,
    ) {}

    /**
     * Every problem found, as text keys with their values. Empty when all is well.
     *
     * @param  Operation|null  $only  Check just what this operation touched.
     * @return list<array{key: string, data: array<string, string>}>
     */
    public function run(?Operation $only = null): array
    {
        return [
            ...$this->unbalancedEntries($only),
            ...($only === null ? $this->unbalancedSheet() : []),
            ...$this->differingDocuments($only),
            ...($only === null ? $this->entriesWithoutDocument() : []),
            ...$this->differingBaki($only),
            ...$this->differingAdvances($only),
            ...$this->differingLent($only),
            ...$this->differingLoans($only),
            ...($only === null ? $this->differingSums() : []),
            ...$this->differingCloses($only),
            ...($only === null ? $this->differingReplays() : []),
        ];
    }

    /**
     * Check everything and keep the result.
     */
    public function record(): AccountCheck
    {
        // One moment for all checks, so a sale saved in between is not mistaken for a problem.
        return DB::transaction(function (): AccountCheck {
            OperationRunner::lock();
            $problems = $this->run();

            return AccountCheck::query()->create(['passed' => $problems === [], 'problems' => $problems]);
        });
    }

    /**
     * @return list<array{key: string, data: array<string, string>}>
     */
    private function unbalancedEntries(?Operation $only): array
    {
        return DB::table('journal_entries')->leftJoin('journal_lines', 'journal_entry_id', '=', 'journal_entries.id')
            ->when($only, fn ($query) => $query->where('operation_id', $only->id))
            ->groupBy('journal_entries.id')->havingRaw('count(journal_lines.id) = 0 or sum(debit) <> sum(credit)')
            ->orderBy('journal_entries.id')->pluck('journal_entries.id')
            ->map(fn (int $id): array => $this->problem('money.check_entry_unbalanced', ['id' => (string) $id]))->all();
    }

    /**
     * What the shop has must equal what it owes, the owner's share and the profit.
     *
     * @return list<array{key: string, data: array<string, string>}>
     */
    private function unbalancedSheet(): array
    {
        $sums = DB::table('journal_lines')->join('accounts', 'accounts.id', '=', 'account_id')
            ->groupBy('type')->selectRaw('type, sum(debit - credit)::text as balance')->pluck('balance', 'type');
        $has = $sums[AccountType::Asset->value] ?? '0';
        $owes = Money::negate(Money::sum($sums->except(AccountType::Asset->value)));

        return Money::compare($has, $owes) === 0 ? [] : [
            $this->problem('money.check_sheet_unbalanced', ['has' => Money::format($has), 'owes' => Money::format($owes)]),
        ];
    }

    /**
     * What each customer owes in the books must be what their contracts and parts bills say.
     *
     * @return list<array{key: string, data: array<string, string>}>
     */
    private function differingBaki(?Operation $only): array
    {
        $account = Account::fixed(AccountCode::CustomerBaki)->id;
        $touched = $only === null ? null : DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_id')
            ->where('operation_id', $only->id)->where('account_id', $account)->distinct()->pluck('customer_id')->all();
        $books = DB::table('journal_lines')->where('account_id', $account)->when($touched !== null, fn ($query) => $query->whereIn('customer_id', $touched))
            ->groupBy('customer_id')->selectRaw('customer_id, sum(debit - credit)::text as balance')->pluck('balance', 'customer_id');
        $due = [];

        foreach (['contracts' => $this->contracts, 'part_sales' => $this->partSales] as $table => $calculator) {
            $customerOf = DB::table($table)->whereNotNull('customer_id')->when($touched !== null, fn ($query) => $query->whereIn('customer_id', $touched))->pluck('customer_id', 'id');
            $sums = $calculator->sums($touched === null ? null : $customerOf->keys()->all());

            foreach ($customerOf as $id => $customerId) {
                $due[$customerId] = Money::add($due[$customerId] ?? '0', $sums[$id]['due']);
            }
        }

        $different = $books->keys()->merge(array_keys($due))->unique()
            ->filter(fn (int $id): bool => Money::compare($books[$id] ?? '0', $due[$id] ?? '0') !== 0);

        return Customer::query()->findMany($different)->map(fn (Customer $customer): array => $this->problem('cng.check_baki_differs', [
            'name' => $customer->name, 'books' => Money::format($books[$customer->id] ?? '0'), 'contracts' => Money::format($due[$customer->id] ?? '0'),
        ]))->values()->all();
    }

    /**
     * The advance of each member of staff in the books must be what was given less what salaries took off.
     *
     * @return list<array{key: string, data: array<string, string>}>
     */
    private function differingAdvances(?Operation $only): array
    {
        $account = Account::fixed(AccountCode::StaffAdvance)->id;
        $ids = $only === null ? Staff::query()->pluck('id')->all() : DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_id')
            ->where('operation_id', $only->id)->where('account_id', $account)->distinct()->pluck('staff_id')->all();
        $sum = fn (string $table, string $column) => DB::table($table)->whereNull('cancelled_at')->whereIn('staff_id', $ids)->groupBy('staff_id')->selectRaw("staff_id, sum({$column})::text as total")->pluck('total', 'staff_id');
        [$books, $given, $used] = [$this->ledger->staffBalances($ids), $sum('staff_advances', 'amount'), $sum('expenses', 'advance_used')];
        $problems = [];

        foreach (Staff::query()->findMany($ids) as $staff) {
            $wanted = Money::sub($given[$staff->id] ?? '0', $used[$staff->id] ?? '0');

            if (Money::compare($books[$staff->id], $wanted) !== 0) {
                $problems[] = $this->problem('expenses.check_advance_differs', ['name' => $staff->name, 'books' => Money::format($books[$staff->id]), 'wanted' => Money::format($wanted)]);
            }
        }

        return $problems;
    }

    /**
     * What each borrower still has: by the books and by the lendings.
     *
     * @return list<array{key: string, data: array<string, string>}>
     */
    private function differingLent(?Operation $only): array
    {
        $borrowers = Borrower::query()->with('lendings')->when($only, fn ($query) => $query->whereKey($this->touched($only, AccountCode::MoneyLent, 'borrower_id')))->get();
        $sums = $this->lendings->sums($borrowers->flatMap->lendings->pluck('id')->all());

        return $this->differingOwed('loans.check_lent_differs', $borrowers, $this->ledger->borrowerBalances($borrowers->pluck('id')->all()),
            fn (Borrower $borrower): string => Money::sum($borrower->lendings->map(fn (Lending $lending): string => $sums[$lending->id]['left'])));
    }

    /**
     * What is owed on each loan, also a deleted one: by the books and by its entries.
     *
     * @return list<array{key: string, data: array<string, string>}>
     */
    private function differingLoans(?Operation $only): array
    {
        $loans = Loan::query()->with(['plan', 'standingEntries'])->when($only, fn ($query) => $query->whereKey($this->touched($only, AccountCode::LoansTaken, 'loan_id')))->get();

        return $this->differingOwed('loans.check_loan_differs', $loans, $this->ledger->loanBalances($loans->pluck('id')->all()), fn (Loan $loan): string => $this->loans->details($loan)['owed']);
    }

    /**
     * The ids an operation wrote lines for in this account.
     *
     * @return list<int>
     */
    private function touched(Operation $only, AccountCode $code, string $column): array
    {
        return DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_id')
            ->where('operation_id', $only->id)->where('account_id', Account::fixed($code)->id)->distinct()->pluck($column)->all();
    }

    /**
     * @param  Collection<int, covariant Model>  $rows  each with a name
     * @param  array<int, string>  $books  by id
     * @param  Closure(Model): string  $wanted
     * @return list<array{key: string, data: array<string, string>}>
     */
    private function differingOwed(string $key, Collection $rows, array $books, Closure $wanted): array
    {
        return $rows->toBase()->map(fn (Model $row): array => ['name' => $row->name, 'books' => $books[$row->id], 'wanted' => $wanted($row)])
            ->filter(fn (array $sums): bool => Money::compare($sums['books'], $sums['wanted']) !== 0)
            ->map(fn (array $sums): array => $this->problem($key, ['name' => $sums['name'], 'books' => Money::format($sums['books']), 'wanted' => Money::format($sums['wanted'])]))->values()->all();
    }

    /**
     * Interest still to come, the cost of the CNGs and parts in stock, and the unpaid bills.
     *
     * @return list<array{key: string, data: array<string, string>}>
     */
    private function differingSums(): array
    {
        $problems = [];
        $wanted = [
            'cng.check_interest_differs' => [AccountCode::UnearnedInterest, Money::sum(array_column($this->contracts->sums(null), 'interest'))],
            'cng.check_stock_differs' => [AccountCode::CngStock, Money::add((string) DB::table('cng_units')->where('status', UnitStatus::InStock)->sum('total_cost'), '0')],
            'parts.check_stock_differs' => [AccountCode::PartsStock, Money::add((string) DB::table('parts')->sum('stock_value'), '0')],
            'expenses.check_unpaid_differs' => [AccountCode::UnpaidBills, $this->expenses->total()],
        ];

        foreach ($wanted as $key => [$code, $amount]) {
            $books = $this->ledger->balance(Account::fixed($code));

            if (Money::compare($books, $amount) !== 0) {
                $problems[] = $this->problem($key, ['books' => Money::format($books), 'wanted' => Money::format($amount)]);
            }
        }

        return $problems;
    }

    /**
     * Go through every CNG, contract and product again, see what would change, and undo it.
     *
     * @return list<array{key: string, data: array<string, string>}>
     */
    private function differingReplays(): array
    {
        $names = [];
        $before = $this->calculatedValues();
        $this->operations->pretend(function () use (&$names, $before): void {
            $replay = function (string $name, Closure $work) use (&$names): void {
                try {
                    DB::transaction($work);
                } catch (Throwable) {
                    // Damaged figures can break the calculation itself, and that is a problem to report.
                    $names[] = $name;
                }
            };

            foreach (CngUnit::query()->with('purchase')->lazyById(self::CHUNK) as $unit) {
                $replay($unit->chassis_no, fn () => $this->unitReplay->run($unit));
            }

            foreach (Contract::query()->lazyById(self::CHUNK) as $contract) {
                $replay($contract->contract_no, fn () => $this->contractReplay->run($contract));
            }

            foreach (Part::query()->with('brand')->lazyById(self::CHUNK) as $part) {
                $replay($part->fullName(), fn () => $this->partReplay->run([$part->id]));
            }

            $names = [...$names, ...array_keys(array_diff_assoc($before, $this->calculatedValues()))];
        });

        return array_map(fn (string $name): array => $this->problem('cng.check_replay_differs', ['name' => $name]), array_values(array_unique($names)));
    }

    /**
     * Everything the replays work out, as one text per CNG, contract and product.
     *
     * @return array<string, string> by chassis number, contract number or product name
     */
    private function calculatedValues(): array
    {
        $events = collect(['customer_payments' => 'amount, interest_part', 'contract_adjustments' => 'amount, interest_part, loss_part', 'contract_returns' => 'due_before, interest_before'])
            ->map(fn (string $columns, string $table): string => "(select string_agg(concat_ws('/', id, {$columns}), ',' order by id) from {$table} where contract_id = contracts.id and cancelled_at is null)");
        $kisti = "(select string_agg(concat_ws('/', number, due_date, amount), ',' order by number) from contract_installments where contract_id = contracts.id)";

        $partRows = collect(['part_sale_items' => 'cost_total', 'part_return_items' => 'cost, discount', 'supplier_return_items' => 'cost', 'part_adjustments' => 'qty_change, value_change'])
            ->map(fn (string $columns, string $table): string => "(select string_agg(concat_ws('/', id, {$columns}), ',' order by id) from {$table} where part_id = parts.id)");
        $products = DB::table('parts')->selectRaw("id, concat_ws('|', qty_on_hand, stock_value, {$partRows->join(', ')}) as value")->pluck('value', 'id');

        return [
            ...Part::query()->with('brand')->get()->mapWithKeys(fn (Part $part): array => [$part->fullName() => $products[$part->id]])->all(),
            ...DB::table('cng_units')->selectRaw("chassis_no as name, concat_ws('/', status, total_cost) as value")->pluck('value', 'name')->all(),
            ...DB::table('contracts')->selectRaw("contract_no as name, concat_ws('|', unit_cost, schedule_base, status, closed_at, {$kisti}, {$events->join(', ')}) as value")->pluck('value', 'name')->all(),
        ];
    }

    /**
     * Documents whose entries in the books are not what the document says.
     *
     * @return list<array{key: string, data: array<string, string>}>
     */
    private function differingDocuments(?Operation $only): array
    {
        $problems = [];

        foreach ($this->documentTypes() as $type => $class) {
            $class::query()->with($class::entryRelations())
                ->when($only, fn (Builder $query) => $query->whereIn('id',
                    JournalEntry::query()->where('operation_id', $only->id)->where('source_type', $type)->select('source_id')
                        ->union(Operation::query()->whereKey($only->id)->where('subject_type', $type)->select('subject_id')->toBase()),
                ))
                ->chunkById(self::CHUNK, function (Collection $documents) use ($type, &$problems): void {
                    $live = JournalEntry::query()->live()->with('lines')->where('source_type', $type)->whereIn('source_id', $documents->modelKeys())->get()->groupBy('source_id');

                    foreach ($documents as $document) {
                        $inBooks = ($live[$document->getKey()] ?? collect())->map(fn (JournalEntry $entry): string => $this->ledger->signature($entry))->sort()->values()->all();
                        $wanted = collect($document->entryDrafts())->map(fn (EntryDraft $draft): string => $draft->signature())->sort()->values()->all();

                        if ($inBooks !== $wanted) {
                            $problems[] = $this->problem('money.check_document_differs', ['type' => 'trans:enums.item_type.'.$type, 'id' => (string) $document->getKey()]);
                        }
                    }
                });
        }

        return $problems;
    }

    /**
     * @return list<array{key: string, data: array<string, string>}>
     */
    private function entriesWithoutDocument(): array
    {
        $query = JournalEntry::query()->live();

        foreach ($this->documentTypes() as $type => $class) {
            $query->whereNot(fn (Builder $query) => $query->where('source_type', $type)->whereIn('source_id', $class::query()->select('id')));
        }

        return $query->orderBy('id')->pluck('id')->map(fn (int $id): array => $this->problem('money.check_document_missing', ['id' => (string) $id]))->all();
    }

    /**
     * @return list<array{key: string, data: array<string, string>}>
     */
    private function differingCloses(?Operation $only): array
    {
        $from = $only === null ? null : JournalEntry::query()->where('operation_id', $only->id)->min('date');

        if ($only !== null && $from === null) {
            return [];
        }

        $problems = [];

        $closes = DayClose::query()->standing()->when($from, fn (Builder $query) => $query->where('date', '>=', $from))->orderBy('date')->get();
        $expected = $this->days->expectedFor($closes);

        foreach ($closes as $close) {
            foreach ($close->counts as $count) {
                if (Money::compare($expected[$count->id], $count->expected) !== 0) {
                    $problems[] = $this->problem('money.check_close_differs', ['date' => $close->date->format('d/m/Y'), 'name' => $count->moneyAccount->name]);
                }
            }
        }

        return $problems;
    }

    /**
     * @return array<string, class-string<Model&HasEntries>>
     */
    private function documentTypes(): array
    {
        return array_filter(Relation::morphMap(), fn (string $class): bool => is_subclass_of($class, HasEntries::class));
    }

    /**
     * @param  array<string, string>  $data
     * @return array{key: string, data: array<string, string>}
     */
    private function problem(string $key, array $data): array
    {
        return ['key' => $key, 'data' => $data];
    }
}
