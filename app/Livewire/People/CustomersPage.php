<?php

namespace App\Livewire\People;

use App\Livewire\Concerns\SavesCustomerForm;
use App\Livewire\Concerns\UsesFormDialog;
use App\Models\Customer;
use App\Services\LedgerService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class CustomersPage extends Component
{
    use SavesCustomerForm, UsesFormDialog, WithPagination;

    #[Url]
    public string $search = '';

    /** @var array<string, ?string> */
    public array $form = self::EMPTY_CUSTOMER;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function save(): void
    {
        $this->askToSaveCustomer($this->form);
    }

    protected function customerSaved(Customer $customer): void
    {
        $this->closeForm();
    }

    public function render(LedgerService $ledger): View
    {
        $customers = Customer::query()->search($this->search)->orderByDesc('is_active')->orderBy('name')->orderBy('id')->paginate(25);

        return view('livewire.people.customers-page', [
            'customers' => $customers,
            'balances' => $ledger->customerBalances($customers->modelKeys()),
        ])->title(__('menu.people_customers'));
    }
}
