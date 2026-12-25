<?php

namespace App\Livewire\Money;

use App\Enums\ContractStatus;
use App\Livewire\Concerns\CollectsMoney;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Operation;
use App\Services\ContractCalculator;
use App\Services\PartSaleCalculator;
use App\Support\Money;
use App\Support\Typed;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ReceivePage extends Component
{
    use CollectsMoney;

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

    public function save(): void
    {
        $this->reviewCollection(Customer::query()->findOrFail($this->customerId));
    }

    protected function collected(Operation $operation): void
    {
        $this->start();
        $this->savedId = $operation->id;
    }

    public function render(ContractCalculator $calculator, PartSaleCalculator $partSales): View
    {
        $contracts = $this->customerId === null ? new Collection : $this->openContracts();
        $sales = $this->customerId === null ? new Collection : $partSales->openOf($this->customerId);
        $typed = array_map(fn (mixed $amount): string => Money::parse(Typed::text($amount)) ?? '0.00', [...array_values((array) ($this->form['amounts'] ?? [])), ...array_values((array) ($this->form['sales'] ?? []))]);

        return view('livewire.money.receive-page', [
            'customer' => $this->customerId === null ? null : Customer::query()->findOrFail($this->customerId),
            'customers' => trim($this->customerSearch) === '' ? collect() : Customer::query()->search($this->customerSearch)->orderBy('name')->limit(8)->get(),
            'bills' => $contracts->toBase()->concat($sales)->sortBy('sequence')->values(),
            'saleSums' => $partSales->sums($sales->modelKeys()),
            'positions' => $calculator->positions($contracts),
            'total' => Money::sum($typed),
            'accounts' => $this->moneyAccounts(),
        ])->title(__('menu.money_receive'));
    }
}
