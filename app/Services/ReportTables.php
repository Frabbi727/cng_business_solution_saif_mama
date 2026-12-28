<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Enums\LendingState;
use App\Enums\LoanEntryType;
use App\Enums\PaymentPurpose;
use App\Enums\Report;
use App\Enums\UnitStatus;
use App\Models\CngUnit;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Expense;
use App\Models\JournalLine;
use App\Models\Lending;
use App\Models\LendingCollection;
use App\Models\LoanEntry;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\PaymentLine;
use App\Models\Supplier;
use App\Support\Money;
use App\Support\Quantity;
use App\Support\ReportTable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lays out each report as a table. The amounts come from the services that own them.
 */
class ReportTables
{
    public function __construct(
        private ReportService $reports,
        private LedgerService $ledger,
        private ContractCalculator $contracts,
        private ExpenseCalculator $expenses,
        private KistiHistory $kisti,
        private LendingCalculator $lendings,
        private LoanCalculator $loans,
    ) {}

    /**
     * @param  int|null  $accountId  only the lines of this account, for the journal
     */
    public function make(Report $report, CarbonImmutable $from, CarbonImmutable $to, ?int $accountId = null): ReportTable
    {
        return match ($report) {
            Report::Profit => $this->profit($from, $to),
            Report::Cash => $this->cash($from, $to),
            Report::Baki => $this->baki(),
            Report::Dena => $this->dena(),
            Report::CngStock => $this->cngStock(),
            Report::PartsStock => $this->partsStock(),
            Report::Expenses => $this->expenses($from, $to),
            Report::CngProfit => $this->cngProfit($from, $to),
            Report::KistiCollection => $this->kistiCollection($from, $to),
            Report::KistiContracts => $this->kistiContracts($from, $to),
            Report::LoansOwed => $this->loansOwed(),
            Report::LoanPayments => $this->loanPayments($from, $to),
            Report::LoanInterest => $this->loanInterest($from, $to),
            Report::MoneyLent => $this->moneyLent(),
            Report::MoneyBack => $this->moneyBack($from, $to),
            Report::LendingInterest => $this->lendingInterest($from, $to),
            Report::TrialBalance => $this->trialBalance($from, $to),
            Report::BalanceSheet => $this->balanceSheet($to),
            Report::Journal => $this->journal($from, $to, $accountId),
        };
    }

    private function profit(CarbonImmutable $from, CarbonImmutable $to): ReportTable
    {
        $profit = $this->reports->profit($from, $to);
        $rows = [];

        foreach (['cng' => __('reports.cng_profit'), 'parts' => __('reports.parts_profit'), 'common' => __('reports.common_costs')] as $division => $label) {
            foreach ($profit[$division]['rows'] as $row) {
                $rows[] = ['name' => $row['name'], 'for' => $label, 'amount' => $row['amount']];
            }
        }

        return new ReportTable($this->columns(['name' => 'text', 'for' => 'text', 'amount' => 'money']), $rows, ['amount' => $profit['total']], hint: __('reports.profit_hint'));
    }

    private function cash(CarbonImmutable $from, CarbonImmutable $to): ReportTable
    {
        $rows = MoneyAccount::query()->with('account')->orderBy('id')->get()->map(fn (MoneyAccount $account): array => [
            'name' => $account->name,
            ...collect($this->reports->statement($account, $from, $to))->only(['opening', 'in', 'out', 'closing'])->all(),
            'url' => route('money.accounts.statement', ['moneyAccount' => $account, 'preset' => 'own', 'from' => $from->toDateString(), 'to' => $to->toDateString()]),
        ])->all();

        return $this->table(['name' => 'text', 'opening' => 'money', 'in' => 'money', 'out' => 'money', 'closing' => 'money'], $rows, ['opening', 'in', 'out', 'closing'], count($rows) > 1 ? __('reports.cash_hint') : null);
    }

    private function baki(): ReportTable
    {
        $baki = array_filter($this->ledger->customerBalances(Customer::query()->pluck('id')->all()), fn (string $balance): bool => ! Money::isZero($balance));
        $toCollect = $this->contracts->toCollect();
        $overdue = [];

        foreach (Contract::query()->whereKey(array_keys($toCollect))->pluck('customer_id', 'id') as $contractId => $customerId) {
            if (! Money::isZero($toCollect[$contractId]['overdue'])) {
                $overdue[$customerId]['amount'] = Money::add($overdue[$customerId]['amount'] ?? '0', $toCollect[$contractId]['overdue']);
                $overdue[$customerId]['since'] = min($overdue[$customerId]['since'] ?? '9999', $toCollect[$contractId]['since']);
            }
        }

        $rows = Customer::query()->findMany(array_keys($baki))->map(fn (Customer $customer): array => [
            'name' => $customer->name, 'phone' => $customer->phone, 'baki' => $baki[$customer->id],
            'overdue' => $overdue[$customer->id]['amount'] ?? '0.00', 'since' => $overdue[$customer->id]['since'] ?? null, 'url' => route('people.customers.show', $customer),
        ])->sort($this->largestFirst('baki'))->values()->all();

        return $this->table(['name' => 'text', 'phone' => 'text', 'since' => 'date', 'overdue' => 'money', 'baki' => 'money'], $rows, ['overdue', 'baki']);
    }

    private function dena(): ReportTable
    {
        $dena = array_filter($this->ledger->supplierBalances(Supplier::query()->pluck('id')->all()), fn (string $balance): bool => ! Money::isZero($balance));
        $suppliers = Supplier::query()->findMany(array_keys($dena))->map(fn (Supplier $supplier): array => [
            'name' => $supplier->name, 'about' => __('accounts.2000'), 'amount' => $dena[$supplier->id], 'url' => route('people.suppliers.show', $supplier),
        ])->sort($this->largestFirst('amount'));
        $ids = $this->expenses->unpaidIds();
        $dues = $this->expenses->dues($ids);
        $bills = Expense::query()->with(['category', 'staff'])->orderBy('date')->orderBy('id')->findMany($ids)->map(fn (Expense $expense): array => [
            'name' => $expense->entryTitle(), 'about' => __('expenses.unpaid').', '.$expense->entryDetail(), 'amount' => $dues[$expense->id], 'url' => route('expenses.edit', $expense),
        ]);

        return $this->table(['name' => 'text', 'about' => 'text', 'amount' => 'money'], [...$suppliers, ...$bills], ['amount']);
    }

    private function cngStock(): ReportTable
    {
        $rows = CngUnit::query()->where('status', UnitStatus::InStock)->with(['brand', 'cngModel', 'color', 'purchase'])->orderBy('id')->get()->map(fn (CngUnit $unit): array => [
            'name' => $unit->name(), 'chassis' => $unit->chassis_no, 'engine' => $unit->engine_no, 'bought_on' => $unit->purchase?->date->toDateString(), 'cost' => $unit->total_cost, 'url' => route('cng.stock.show', $unit),
        ])->all();

        return $this->table(['name' => 'text', 'chassis' => 'text', 'engine' => 'text', 'bought_on' => 'date', 'cost' => 'money'], $rows, ['cost']);
    }

    private function partsStock(): ReportTable
    {
        $rows = Part::query()->where(fn ($query) => $query->where('is_active', true)->orWhere('qty_on_hand', '>', 0))->with(['brand', 'unit'])->orderBy('name')->orderBy('id')->get()->map(fn (Part $part): array => [
            'name' => $part->fullName(), 'low' => $part->is_active && $part->isLow() ? __('parts.low') : null, 'qty' => $part->qty_on_hand, 'unit' => $part->unit->name,
            'average' => Quantity::isZero($part->qty_on_hand) ? null : Money::share($part->stock_value, '1', $part->qty_on_hand), 'value' => $part->stock_value, 'url' => route('parts.stock.show', $part),
        ])->all();

        return $this->table(['name' => 'text', 'low' => 'text', 'qty' => 'quantity', 'unit' => 'text', 'average' => 'money', 'value' => 'money'], $rows, ['value']);
    }

    private function expenses(CarbonImmutable $from, CarbonImmutable $to): ReportTable
    {
        return $this->table(['name' => 'text', 'cng' => 'money', 'parts' => 'money', 'common' => 'money', 'total' => 'money'], $this->reports->expensesByName($from, $to), ['cng', 'parts', 'common', 'total']);
    }

    private function cngProfit(CarbonImmutable $from, CarbonImmutable $to): ReportTable
    {
        $contracts = Contract::query()->standing()->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->with(['customer', 'unit.brand', 'unit.cngModel', 'unit.color'])->orderByDesc('date')->orderByDesc('id')->get();
        $profits = $this->reports->contractProfits($from, $to);
        $rows = $contracts->map(fn (Contract $contract): array => [
            'name' => $contract->unit->name(), 'contract' => $contract->contract_no, 'date' => $contract->date->toDateString(), 'chassis' => $contract->unit->chassis_no, 'customer' => $contract->customer->name,
            ...$profits[$contract->id], 'url' => route('cng.contracts.show', $contract),
        ])->all();
        $amounts = ['sale', 'cost', 'interest', 'other', 'loss', 'profit'];

        return $this->table(['name' => 'text', 'contract' => 'text', 'date' => 'date', 'chassis' => 'text', 'customer' => 'text', ...array_fill_keys($amounts, 'money')], $rows, $amounts, __('reports.cng_profit_hint'));
    }

    /**
     * All money received on kisti contracts, one row for each money account it went into.
     */
    private function kistiCollection(CarbonImmutable $from, CarbonImmutable $to): ReportTable
    {
        $days = [$from->toDateString(), $to->toDateString()];
        $payments = CustomerPayment::query()->standing()->whereBetween('date', $days)->whereHas('contract')->with(['contract.customer', 'paymentLines.moneyAccount'])->get();
        $sales = Contract::query()->standing()->whereBetween('date', $days)->where('tenure_months', '>', 0)->with(['customer', 'paymentLines.moneyAccount'])->get();
        $history = $this->kisti->of(new Collection($payments->pluck('contract')->unique('id')->all()));
        $row = fn (Contract $contract, CarbonImmutable $date, PaymentLine $line, ?string $receipt, array $amounts): array => [
            'account' => $line->moneyAccount->name, 'name' => $contract->customer->name, 'contract' => $contract->contract_no, 'receipt' => $receipt, 'date' => $date->toDateString(),
            'down' => '0.00', 'kisti' => '0.00', 'ahead' => '0.00', ...$amounts, 'total' => $line->amount, 'url' => route('cng.contracts.show', $contract),
        ];
        $rows = $sales->flatMap(fn (Contract $sale) => $sale->linesFor(PaymentPurpose::Payment)->map(fn (PaymentLine $line): array => $row($sale, $sale->date, $line, null, ['down' => $line->amount])))->all();

        foreach ($payments as $payment) {
            $ahead = Money::sum(collect($history[$payment->contract_id]['payments'][$payment->id] ?? [])->where('is_ahead', true)->pluck('amount'));
            $now = Money::sub($payment->amount, $ahead);

            foreach ($payment->linesFor(PaymentPurpose::Payment) as $line) {
                $part = Money::compare($line->amount, $now) < 0 ? $line->amount : $now;
                $now = Money::sub($now, $part);
                $rows[] = $row($payment->contract, $payment->date, $line, $payment->receipt_no, ['kisti' => $part, 'ahead' => Money::sub($line->amount, $part)]);
            }
        }

        $rows = collect($rows)->sortBy([['account', 'asc'], ['date', 'desc'], ['contract', 'desc'], ['receipt', 'desc']])->values()->all();
        $amounts = ['down', 'kisti', 'ahead', 'total'];

        return $this->table(['account' => 'text', 'name' => 'text', 'contract' => 'text', 'receipt' => 'text', 'date' => 'date', ...array_fill_keys($amounts, 'money')], $rows, $amounts, __('reports.kisti_collection_hint'));
    }

    /**
     * The kisti contracts sold on these days, as they stand today.
     */
    private function kistiContracts(CarbonImmutable $from, CarbonImmutable $to): ReportTable
    {
        $contracts = Contract::query()->standing()->whereBetween('date', [$from->toDateString(), $to->toDateString()])->where('tenure_months', '>', 0)
            ->with('customer')->orderByDesc('date')->orderByDesc('id')->get();
        $positions = $this->contracts->positions($contracts);
        $rows = $contracts->map(fn (Contract $contract): array => [
            'name' => $contract->customer->name, 'contract' => $contract->contract_no, 'date' => $contract->date->toDateString(), 'status' => $contract->status->label(),
            'contract_value' => Money::sum([$contract->netPrice(), $contract->interest_total, $positions[$contract->id]['charged']]),
            'received' => Money::add($contract->down_payment, $positions[$contract->id]['paid']), 'waived' => $positions[$contract->id]['waived'],
            'overdue' => $positions[$contract->id]['overdue'], 'baki' => $positions[$contract->id]['due'], 'url' => route('cng.contracts.show', $contract),
        ])->all();
        $amounts = ['contract_value', 'received', 'waived', 'overdue', 'baki'];

        return $this->table(['name' => 'text', 'contract' => 'text', 'date' => 'date', 'status' => 'text', ...array_fill_keys($amounts, 'money')], $rows, $amounts, __('reports.kisti_contracts_hint'));
    }

    /**
     * Every loan that still has something owed.
     */
    private function loansOwed(): ReportTable
    {
        $rows = $this->loans->all()->reject(fn (array $row): bool => Money::isZero($row['details']['owed']))->map(fn (array $row): array => [
            'name' => $row['loan']->name, 'about' => $row['loan']->lender.', '.$row['loan']->kind->label(), 'next' => $row['details']['next']['due_date'] ?? null,
            ...array_intersect_key($row['details'], array_flip(['taken', 'repaid', 'waived', 'overdue', 'owed'])), 'url' => route('loans.taken.show', $row['loan']),
        ])->sort($this->largestFirst('owed'))->values()->all();
        $amounts = ['taken', 'repaid', 'waived', 'overdue', 'owed'];

        return $this->table(['name' => 'text', 'about' => 'text', 'next' => 'date', ...array_fill_keys($amounts, 'money')], $rows, $amounts);
    }

    private function loanPayments(CarbonImmutable $from, CarbonImmutable $to): ReportTable
    {
        $rows = $this->loanEntries($from, $to)->where('type', LoanEntryType::Repaid)->with('paymentLines.moneyAccount')->orderByDesc('date')->orderByDesc('id')->get()
            ->map(fn (LoanEntry $entry): array => [
                'name' => $entry->loan->name, 'about' => $entry->loan->lender, 'date' => $entry->date->toDateString(), 'account' => $entry->linesInWords(PaymentPurpose::Payment),
                'principal' => $entry->principal, 'interest' => $entry->interest, 'total' => $entry->amount, 'url' => $entry->correctionUrl(),
            ])->all();
        $amounts = ['principal', 'interest', 'total'];

        return $this->table(['name' => 'text', 'about' => 'text', 'date' => 'date', 'account' => 'text', ...array_fill_keys($amounts, 'money')], $rows, $amounts);
    }

    /**
     * The interest of each loan: paid with an installment, and added by the lender. This is what profit counts.
     */
    private function loanInterest(CarbonImmutable $from, CarbonImmutable $to): ReportTable
    {
        $rows = $this->loanEntries($from, $to)->where('interest', '>', 0)->get()->groupBy('loan_id')->map(function (Collection $entries): array {
            $of = fn (LoanEntryType $type): string => Money::sum($entries->where('type', $type)->pluck('interest'));
            [$paid, $added] = [$of(LoanEntryType::Repaid), $of(LoanEntryType::Interest)];

            return [
                'name' => $entries->first()->loan->name, 'about' => $entries->first()->loan->lender, 'paid' => $paid, 'added' => $added,
                'total' => Money::add($paid, $added), 'url' => route('loans.taken.show', $entries->first()->loan),
            ];
        })->sort($this->largestFirst('total'))->values()->all();
        $amounts = ['paid', 'added', 'total'];

        return $this->table(['name' => 'text', 'about' => 'text', ...array_fill_keys($amounts, 'money')], $rows, $amounts);
    }

    /**
     * @return Builder<LoanEntry>
     */
    private function loanEntries(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return LoanEntry::query()->standing()->with('loan')->whereBetween('date', [$from->toDateString(), $to->toDateString()]);
    }

    /**
     * Every lending that still has money out.
     */
    private function moneyLent(): ReportTable
    {
        $sums = array_filter($this->lendings->sums(null), fn (array $sum): bool => ! Money::isZero($sum['left']));
        $rows = Lending::query()->with('borrower')->findMany(array_keys($sums))->map(fn (Lending $lending): array => [
            'name' => $lending->borrower->name, 'phone' => $lending->borrower->phone, 'about' => $lending->description, 'date' => $lending->date->toDateString(), 'due_back' => $lending->return_date?->toDateString(),
            'lent' => $lending->amount, 'back' => $sums[$lending->id]['back'], 'waived' => $sums[$lending->id]['waived'],
            'overdue' => $this->lendings->state($lending, $sums[$lending->id]) === LendingState::Overdue ? $sums[$lending->id]['left'] : '0.00',
            'left' => $sums[$lending->id]['left'], 'url' => route('loans.lent.borrowers.show', $lending->borrower_id),
        ])->sort($this->largestFirst('left'))->values()->all();
        $amounts = ['lent', 'back', 'waived', 'overdue', 'left'];

        return $this->table(['name' => 'text', 'phone' => 'text', 'about' => 'text', 'date' => 'date', 'due_back' => 'date', ...array_fill_keys($amounts, 'money')], $rows, $amounts);
    }

    private function moneyBack(CarbonImmutable $from, CarbonImmutable $to): ReportTable
    {
        $rows = LendingCollection::query()->standing()->where('is_waived', false)->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->with(['lending.borrower', 'paymentLines.moneyAccount'])->orderByDesc('date')->orderByDesc('id')->get()->map(fn (LendingCollection $back): array => [
                'name' => $back->lending->borrower->name, 'about' => $back->lending->description, 'date' => $back->date->toDateString(), 'into' => $back->linesInWords(PaymentPurpose::Payment),
                'principal' => $back->principal, 'interest' => $back->interest, 'total' => $back->amount, 'url' => $back->correctionUrl(),
            ])->all();
        $amounts = ['principal', 'interest', 'total'];

        return $this->table(['name' => 'text', 'about' => 'text', 'date' => 'date', 'into' => 'text', ...array_fill_keys($amounts, 'money')], $rows, $amounts);
    }

    /**
     * The interest that came in from each borrower. This is what profit counts.
     */
    private function lendingInterest(CarbonImmutable $from, CarbonImmutable $to): ReportTable
    {
        $rows = LendingCollection::query()->standing()->where('interest', '>', 0)->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->with('lending.borrower')->get()->groupBy('lending.borrower_id')->map(fn (Collection $backs, int $borrowerId): array => [
                'name' => $backs->first()->lending->borrower->name, 'phone' => $backs->first()->lending->borrower->phone,
                'interest' => Money::sum($backs->pluck('interest')), 'url' => route('loans.lent.borrowers.show', $borrowerId),
            ])->sort($this->largestFirst('interest'))->values()->all();

        return $this->table(['name' => 'text', 'phone' => 'text', 'interest' => 'money'], $rows, ['interest'], __('reports.lending_interest_hint'));
    }

    private function trialBalance(CarbonImmutable $from, CarbonImmutable $to): ReportTable
    {
        $shown = fn (string $amount): ?string => Money::compare($amount, '0') > 0 ? $amount : null;
        $rows = $this->reports->trialBalance($from, $to)->map(fn (array $account): array => [
            'code' => $account['code'], 'name' => $account['name'],
            'opening_debit' => $shown($account['opening']), 'opening_credit' => $shown(Money::negate($account['opening'])),
            'period_debit' => $shown($account['debit']), 'period_credit' => $shown($account['credit']),
            'closing_debit' => $shown($account['closing']), 'closing_credit' => $shown(Money::negate($account['closing'])),
        ])->all();
        $amounts = ['opening_debit', 'opening_credit', 'period_debit', 'period_credit', 'closing_debit', 'closing_credit'];
        $table = $this->table(['code' => 'text', 'name' => 'text', ...array_fill_keys($amounts, 'money')], $rows, $amounts);
        $matches = collect(['opening', 'period', 'closing'])->every(fn (string $part): bool => Money::compare($table->totals["{$part}_debit"], $table->totals["{$part}_credit"]) === 0);
        $table->hint = $matches ? __('reports.trial_matches') : __('reports.trial_differs');

        return $table;
    }

    private function balanceSheet(CarbonImmutable $day): ReportTable
    {
        $accounts = $this->reports->accountBalances($day)->groupBy(fn (array $account): string => $account['type']->value);
        $rows = [];

        foreach (['assets' => AccountType::Asset, 'liabilities' => AccountType::Liability, 'owner_part' => AccountType::Equity] as $section => $type) {
            foreach ($accounts->get($type->value, []) as $account) {
                $rows[] = ['name' => $account['name'], 'section' => __("reports.{$section}"), 'amount' => $type->growsWithDebit() ? $account['balance'] : Money::negate($account['balance'])];
            }
        }

        $profit = Money::negate(Money::sum($accounts->only([AccountType::Income->value, AccountType::Expense->value])->flatten(1)->pluck('balance')));
        $rows[] = ['name' => __('reports.profit_so_far'), 'section' => __('reports.owner_part'), 'amount' => $profit];
        $sum = fn (string $section): string => Money::format(Money::sum(collect($rows)->where('section', __("reports.{$section}"))->pluck('amount')));

        return new ReportTable($this->columns(['name' => 'text', 'section' => 'text', 'amount' => 'money']), $rows,
            hint: $this->upTo($day).' '.__('reports.sheet_sums', ['assets' => $sum('assets'), 'liabilities' => $sum('liabilities'), 'owner' => $sum('owner_part')]));
    }

    private function journal(CarbonImmutable $from, CarbonImmutable $to, ?int $accountId): ReportTable
    {
        $lines = $this->reports->journal($from, $to)->when($accountId !== null, fn ($lines) => $lines->where('account_id', $accountId));
        $sums = (clone $lines)->toBase()->reorder()->select(DB::raw('coalesce(sum(debit), 0)::numeric(16, 2)::text as debit, coalesce(sum(credit), 0)::numeric(16, 2)::text as credit'))->first();
        $show = fn (string $amount): ?string => Money::isZero($amount) ? null : $amount;

        return new ReportTable(
            $this->columns(['date' => 'date', 'entry' => 'text', 'about' => 'text', 'name' => 'text', 'debit' => 'money', 'credit' => 'money']), $lines, ['debit' => $sums->debit, 'credit' => $sums->credit],
            fn (JournalLine $line): array => [
                'name' => $line->account->label(), 'date' => $line->entry->date->toDateString(), 'entry' => (string) $line->journal_entry_id,
                'about' => ($line->entry->reverses_id === null ? '' : __('reports.taken_back', ['entry' => $line->entry->reverses_id]).' ').$line->entry->source->entryTitle(),
                'debit' => $show($line->debit), 'credit' => $show($line->credit),
            ],
        );
    }

    private function upTo(CarbonImmutable $day): string
    {
        return __('reports.up_to', ['date' => $day->format('d/m/Y')]);
    }

    /**
     * @param  array<string, string>  $columns  types by key
     * @param  list<array<string, ?string>>  $rows
     * @param  list<string>  $summed  columns with a total
     */
    private function table(array $columns, array $rows, array $summed, ?string $hint = null): ReportTable
    {
        $totals = array_map(fn (string $column): string => Money::sum(array_filter(array_column($rows, $column))), array_combine($summed, $summed));

        return new ReportTable($this->columns($columns), $rows, $totals, hint: $hint);
    }

    /**
     * @param  array<string, string>  $types
     * @return array<string, array{label: string, type: string}>
     */
    private function columns(array $types): array
    {
        return collect($types)->map(fn (string $type, string $key): array => ['label' => __("reports.column.{$key}"), 'type' => $type])->all();
    }

    private function largestFirst(string $column): \Closure
    {
        return fn (array $a, array $b): int => Money::compare($b[$column], $a[$column]) ?: strcmp($a['name'], $b['name']);
    }
}
