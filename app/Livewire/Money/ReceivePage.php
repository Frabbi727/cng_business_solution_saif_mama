<?php

namespace App\Livewire\Money;

use App\Enums\ContractStatus;
use App\Enums\PaymentPurpose;
use App\Livewire\Concerns\CollectsMoney;
use App\Livewire\Concerns\ShowsMoneyHistory;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Operation;
use App\Services\ContractCalculator;
use App\Services\LedgerService;
use App\Services\PartSaleCalculator;
use App\Support\Money;
use App\Support\Typed;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ReceivePage extends Component
{
    use CollectsMoney, ShowsMoneyHistory;

    public string $customerSearch = '';

    #[Locked]
    public ?int $customerId = null;

    /** The operation just saved, to offer its receipt. */
    #[Locked]
    public ?int $savedId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        $this->start();
        $customer = request()->query('customer');

        if (is_string($customer) && ctype_digit($customer) && strlen($customer) < 19 && Customer::query()->whereKey((int) $customer)->exists()) {
            $this->chooseCustomer((int) $customer);
        }
    }

    private function start(): void
    {
        $this->startRequest();
        $this->customerId = null;
        $this->form = ['date' => today()->toDateString(), 'amounts' => [], 'sales' => [], 'lines' => $this->firstLine(), 'note' => ''];
    }

    public function chooseCustomer(int $id): void
    {
        $this->customerId = Customer::query()->findOrFail($id)->id;
        $this->reset('customerSearch', 'savedId');
        $this->resetErrorBag();
        $contracts = $this->openContracts();
        $this->form['amounts'] = $this->form['sales'] = [];

        // What is overdue or due today is filled in. The rest stays empty.
        foreach (app(ContractCalculator::class)->positions($contracts) as $contractId => $position) {
            $amount = Money::add($position['overdue'], $position['today']);
            $this->form['amounts'][$contractId] = Money::isZero($amount) ? '' : $amount;
        }

        // Parts baki has no day it is due, so nothing is filled in.
        foreach (app(PartSaleCalculator::class)->openOf($id) as $sale) {
            $this->form['sales'][$sale->id] = '';
        }
    }

    public function changeCustomer(): void
    {
        $this->start();
        $this->resetErrorBag();
    }

    /**
     * @return Collection<int, Contract>
     */
    private function openContracts(): Collection
    {
        return Contract::query()->with(['unit.brand', 'unit.cngModel', 'unit.color', 'installments'])
            ->where('customer_id', $this->customerId)->where('status', ContractStatus::Active)->orderBy('sequence')->get();
    }

    /**
     * Who matches the search, or everybody who owes with the largest due first.
     *
     * @return array{Collection<int, Customer>, array<int, string>} the customers, and what each owes by customer id
     */
    private function customersToChoose(LedgerService $ledger): array
    {
        if (trim($this->customerSearch) !== '') {
            $customers = Customer::query()->search($this->customerSearch)->orderBy('name')->limit(8)->get();

            return [$customers, $ledger->customerBalances($customers->modelKeys())];
        }

        $dues = array_filter($ledger->customerBalances(Customer::query()->pluck('id')->all()), fn (string $due): bool => Money::compare($due, '0') > 0);
        uasort($dues, fn (string $one, string $other): int => Money::compare($other, $one));
        $customers = Customer::query()->findMany(array_keys($dues));

        return [$customers->sortBy(fn (Customer $customer): int => array_search($customer->id, array_keys($dues), true))->values(), $dues];
    }

    public function save(): void
    {
        $this->reviewCollection(Customer::query()->findOrFail($this->customerId));
    }

    protected function collected(Operation $operation): void
    {
        $this->start();
        $this->savedId = $operation->id;
    }

    /**
     * Earlier payments of the chosen customer, or of all of them. A salesman sees one customer at a time, as on the customer page.
     */
    private function paymentHistory(): ?LengthAwarePaginator
    {
        $isOwner = Gate::allows('owner');

        if ($this->customerId === null && ! $isOwner) {
            return null;
        }

        $ofCustomer = fn (Builder $query, Closure $customer) => $query
            ->whereHas('contract', fn (Builder $contract) => $contract->whereHas('customer', $customer))
            ->orWhereHas('partSale', fn (Builder $sale) => $sale->whereHas('customer', $customer));

        return $this->historyRows(
            CustomerPayment::query()->with(['contract.customer', 'partSale.customer', 'paymentLines.moneyAccount'])
                ->when($this->customerId !== null, fn (Builder $query) => $query->where(fn (Builder $query) => $ofCustomer($query, fn (Builder $customer) => $customer->whereKey($this->customerId)))),
            fn (Builder $query, string $words, string $like) => $query
                ->orWhereLike('receipt_no', $like)
                ->orWhere(fn (Builder $query) => $query->whereLike('note', $like)->when(! $isOwner, fn (Builder $query) => $query->whereNull('settlement_id')))
                ->orWhereHas('contract', fn (Builder $contract) => $contract->whereLike('contract_no', $like))
                ->orWhereHas('partSale', fn (Builder $sale) => $sale->whereLike('sale_no', $like))
                ->orWhereHas('paymentLines', fn (Builder $line) => $line->whereLike('note', $like)->orWhereHas('moneyAccount', fn (Builder $account) => $account->whereLike('name', $like)))
                ->orWhere(fn (Builder $query) => $ofCustomer($query, fn (Builder $customer) => $customer->search($words))),
            fn (CustomerPayment $payment): array => [
                'way' => 'in',
                'title' => $this->customerId === null ? $payment->bill()->customer->name : $payment->receipt_no,
                'detail' => implode(', ', array_filter([$this->customerId === null ? $payment->receipt_no : null, $payment->bill()->billNo(), $this->accountsOf($payment, PaymentPurpose::Payment)])),
                'note' => $isOwner || ! $payment->hasPrivateNote() ? $payment->note : null,
                'view' => $payment->part_sale_id === null ? route('cng.contracts.show', $payment->contract_id) : route('parts.sales.show', $payment->part_sale_id),
                'url' => $isOwner ? $payment->correctionUrl() : null,
                'print' => route('print.receipts', $payment->operation_id),
            ],
        );
    }

    public function render(ContractCalculator $calculator, PartSaleCalculator $partSales, LedgerService $ledger): View
    {
        $contracts = $this->customerId === null ? new Collection : $this->openContracts();
        $sales = $this->customerId === null ? new Collection : $partSales->openOf($this->customerId);
        $typed = array_map(fn (mixed $amount): string => Money::parse(Typed::text($amount)) ?? '0.00', [...array_values((array) ($this->form['amounts'] ?? [])), ...array_values((array) ($this->form['sales'] ?? []))]);

        $positions = $calculator->positions($contracts);
        $saleSums = $partSales->sums($sales->modelKeys());
        [$customers, $customerDues] = $this->customerId === null ? $this->customersToChoose($ledger) : [new Collection, []];

        return view('livewire.money.receive-page', [
            'customer' => $this->customerId === null ? null : Customer::query()->findOrFail($this->customerId),
            'customers' => $customers,
            'customerDues' => $customerDues,
            'totalDue' => Money::sum([...array_column($positions, 'due'), ...array_column($saleSums, 'due')]),
            'payments' => $this->paymentHistory(),
            'bills' => $contracts->toBase()->concat($sales)->sortBy('sequence')->values(),
            'saleSums' => $saleSums,
            'positions' => $positions,
            'total' => Money::sum($typed),
            'accounts' => $this->moneyAccounts(),
        ])->title(__('menu.money_receive'));
    }
}
