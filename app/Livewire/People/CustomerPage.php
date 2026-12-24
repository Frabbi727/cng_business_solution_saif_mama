<?php

namespace App\Livewire\People;

use App\Livewire\Concerns\EditsPerson;
use App\Livewire\Concerns\SavesCustomerForm;
use App\Models\Customer;
use App\Services\ContractCalculator;
use App\Services\LedgerService;
use App\Services\ReportService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CustomerPage extends Component
{
    use EditsPerson, SavesCustomerForm;

    #[Locked]
    public Customer $customer;

    public function save(): void
    {
        Gate::authorize('owner');
        $this->askToSaveCustomer($this->form, $this->customer->id);
    }

    protected function customerSaved(Customer $customer): void
    {
        $this->customer = $customer;
        $this->stop();
    }

    protected function person(): Customer
    {
        return $this->customer;
    }

    protected function listRoute(): string
    {
        return 'people.customers';
    }

    protected function fields(): array
    {
        return array_keys(self::EMPTY_CUSTOMER);
    }

    public function render(LedgerService $ledger, ContractCalculator $calculator, ReportService $reports): View
    {
        $contracts = $this->customer->contracts()->with(['customer', 'unit.brand', 'unit.cngModel', 'unit.color'])->orderByDesc('id')->get();

        return view('livewire.people.customer-page', [
            'baki' => $ledger->customerBalance($this->customer),
            'history' => $reports->partyHistory($this->customer),
            'contracts' => $contracts,
            'sums' => $calculator->sums($contracts->modelKeys()),
        ])->title($this->customer->name);
    }
}
