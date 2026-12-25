<?php

namespace App\Livewire\People;

use App\Livewire\Concerns\EditsPerson;
use App\Models\Customer;
use App\Models\PartSale;
use App\Services\ContractCalculator;
use App\Services\CustomerCalculator;
use App\Services\LedgerService;
use App\Services\PartSaleCalculator;
use App\Services\ReportService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CustomerPage extends Component
{
    use EditsPerson;

    #[Locked]
    public Customer $customer;

    protected function person(): Customer
    {
        return $this->customer;
    }

    protected function listRoute(): string
    {
        return 'people.customers';
    }

    public function render(LedgerService $ledger, ContractCalculator $calculator, PartSaleCalculator $partSales, ReportService $reports, CustomerCalculator $customers): View
    {
        $contracts = $this->customer->contracts()->with(['customer', 'unit.brand', 'unit.cngModel', 'unit.color'])->orderByDesc('id')->get();
        $bills = PartSale::query()->standing()->with('customer')->where('customer_id', $this->customer->id)->orderByDesc('date')->orderByDesc('id')->paginate(10, pageName: 'bills');

        return view('livewire.people.customer-page', [
            'totals' => $customers->totals([$this->customer->id])[$this->customer->id],
            'baki' => $ledger->customerBalance($this->customer),
            'history' => $reports->partyHistory($this->customer),
            'contracts' => $contracts,
            'sums' => $calculator->sums($contracts->modelKeys()),
            'partSales' => $bills,
            'saleSums' => $partSales->sums($bills->modelKeys()),
        ])->title($this->customer->name)->layoutData(['heading' => __('menu.people_customers'), 'back' => route('people.customers')]);
    }
}
