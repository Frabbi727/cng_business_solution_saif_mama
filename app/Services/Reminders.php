<?php

namespace App\Services;

use App\Enums\KistiState;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\RecurringExpense;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Money;
use App\Support\Month;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Everything to collect and to pay: late, today, coming, and owed without a date. Worked out from the records, so a paid row is gone by itself.
 *
 * @phpstan-type Row array{key: string, kind: string, collect: bool, name: string, about: string, amount: string, date: ?string, url: string, phone: ?string, receive: ?string}
 */
class Reminders
{
    private const DAYS_AHEAD = 7;

    public function __construct(
        private ContractCalculator $contracts,
        private LoanCalculator $loans,
        private LendingCalculator $lendings,
        private ExpenseCalculator $expenses,
        private LedgerService $ledger,
    ) {}

    /**
     * What must be collected or paid today or since earlier.
     *
     * @return Collection<int, Row>
     */
    public function dueNow(User $user): Collection
    {
        return $this->dated($user)->filter(fn (array $row): bool => $row['date'] !== null && $row['date'] <= today()->toDateString())->values();
    }

    /**
     * @return array<string, Collection<int, Row>> late, today, soon, later and undated, without the empty ones
     */
    public function groups(User $user): array
    {
        $today = today()->toDateString();
        $soon = today()->addDays(self::DAYS_AHEAD)->toDateString();
        $rows = $this->dated($user)->concat($user->isOwner() ? $this->undated() : [])->sortBy(fn (array $row): string => $row['date'] ?? '9')
            ->groupBy(fn (array $row): string => match (true) {
                $row['date'] === null => 'undated',
                $row['date'] < $today => 'late',
                $row['date'] === $today => 'today',
                $row['date'] <= $soon => 'soon',
                default => 'later',
            });

        return collect(['late', 'today', 'soon', 'later', 'undated'])->filter(fn (string $group): bool => $rows->has($group))
            ->mapWithKeys(fn (string $group): array => [$group => $rows[$group]->values()])->all();
    }

    /**
     * @return Collection<int, Row>
     */
    private function dated(User $user): Collection
    {
        $rows = $this->installments();

        return $user->isOwner() ? $rows->concat($this->loansTaken())->concat($this->moneyLent())->concat($this->monthlyExpenses()) : $rows;
    }

    /**
     * For each contract what is late, what is for today, and the next instalment after that.
     *
     * @return Collection<int, Row>
     */
    private function installments(): Collection
    {
        $contracts = $this->contracts->open();
        $positions = $this->contracts->positions($contracts);

        return $contracts->toBase()->flatMap(function (Contract $contract) use ($positions): array {
            $position = $positions[$contract->id];
            $since = array_find($position['schedule'], fn (array $row): bool => $row['state'] !== KistiState::Paid)['due_date'] ?? null;
            $row = fn (string $part, string $amount, string $date): array => $this->row("contract-{$contract->id}-{$part}", 'kisti', true, $contract->customer->name, __('reminders.kisti', ['contract' => $contract->contract_no]), $amount, $date,
                route('cng.contracts.show', $contract), $contract->customer->phone, route('money.receive', ['customer' => $contract->customer_id]));

            return array_values(array_filter([
                Money::isZero($position['overdue']) ? null : $row('late', $position['overdue'], $since),
                Money::isZero($position['today']) ? null : $row('today', $position['today'], today()->toDateString()),
                $position['next'] === null ? null : $row('next', $position['next']['amount'], $position['next']['date']),
            ]));
        });
    }

    /**
     * @return Collection<int, Row>
     */
    private function loansTaken(): Collection
    {
        return collect(['now' => $this->loans->dueNow(), 'next' => $this->loans->upcoming()])->flatMap(fn (Collection $rows, string $part): Collection => $rows
            ->map(fn (array $row): array => $this->row("loan-{$row['loan']->id}-{$part}", 'loan', false, $row['loan']->name, __('reminders.loan'), $row['amount'], $row['due_date'], route('loans.taken.show', $row['loan']))));
    }

    /**
     * @return Collection<int, Row>
     */
    private function moneyLent(): Collection
    {
        return $this->lendings->open()->map(fn (array $row): array => $this->row("lending-{$row['lending']->id}", 'lent', true, $row['lending']->borrower->name, __('reminders.lent'), $row['left'],
            $row['lending']->return_date?->toDateString(), route('loans.lent.borrowers.show', $row['lending']->borrower_id), $row['lending']->borrower->phone));
    }

    /**
     * Monthly expenses that are not entered. Last month counts too, or a rent missed on the 31st would be forgotten on the 1st.
     *
     * @return Collection<int, Row>
     */
    private function monthlyExpenses(): Collection
    {
        $month = Month::current();

        return collect([$month->subMonth(), $month, $month->addMonth()])->flatMap(fn (CarbonImmutable $month): Collection => RecurringExpense::query()->missingIn($month)->orderBy('id')->get()->toBase()
            ->map(fn (RecurringExpense $item): array => $this->row("monthly-{$item->id}-{$month->format('Y-m')}", 'missing', false, $item->name, __('reminders.monthly', ['month' => $month->format('m/Y')]), $item->amount,
                $item->dueOn($month)->toDateString(), route('expenses.monthly', ['month' => $month->format('Y-m')]))));
    }

    /**
     * Dues nobody agreed a day for. What a customer owes on instalments has its days, so it is left out.
     *
     * @return Collection<int, Row>
     */
    private function undated(): Collection
    {
        $contracts = $this->contracts->open();
        $positions = $this->contracts->positions($contracts);
        $planned = $contracts->groupBy('customer_id')->map(fn (Collection $own): string => Money::sum($own->flatMap(
            fn (Contract $contract): array => array_map(fn (array $row): string => Money::sub($row['amount'], $row['covered']), $positions[$contract->id]['schedule']),
        )));
        $isOwed = fn (string $amount): bool => Money::compare($amount, '0') > 0;

        $baki = collect($this->ledger->customerBalances(Customer::query()->pluck('id')->all()))->map(fn (string $balance, int $id): string => Money::sub($balance, $planned[$id] ?? '0'))->filter($isOwed);
        $dena = collect($this->ledger->supplierBalances(Supplier::query()->pluck('id')->all()))->filter($isOwed);
        $unpaid = $this->expenses->unpaidIds();
        $dues = $this->expenses->dues($unpaid);

        return collect()
            ->concat(Customer::query()->orderBy('name')->orderBy('id')->findMany($baki->keys())->map(fn (Customer $customer): array => $this->row("customer-{$customer->id}", 'customer', true, $customer->name, __('reminders.customer'), $baki[$customer->id], null,
                route('people.customers.show', $customer), $customer->phone, route('money.receive', ['customer' => $customer->id]))))
            ->concat(Supplier::query()->orderBy('name')->orderBy('id')->findMany($dena->keys())->map(fn (Supplier $supplier): array => $this->row("supplier-{$supplier->id}", 'supplier', false, $supplier->name, __('reminders.supplier'), $dena[$supplier->id], null,
                route('people.suppliers.show', $supplier), $supplier->phone)))
            ->concat(Expense::query()->with(['category', 'staff'])->orderBy('date')->orderBy('id')->findMany($unpaid)->map(fn (Expense $expense): array => $this->row("expense-{$expense->id}", 'expense', false, $expense->entryTitle(),
                __('reminders.expense', ['month' => $expense->period->format('m/Y')]), $dues[$expense->id], null, route('expenses.unpaid'))));
    }

    /**
     * @return Row
     */
    private function row(string $key, string $kind, bool $collect, string $name, string $about, string $amount, ?string $date, string $url, ?string $phone = null, ?string $receive = null): array
    {
        return compact('key', 'kind', 'collect', 'name', 'about', 'amount', 'date', 'url', 'phone', 'receive');
    }
}
