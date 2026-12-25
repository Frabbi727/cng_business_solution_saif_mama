<?php

namespace App\Livewire\People;

use App\Livewire\Concerns\SavesCustomerForm;
use App\Models\Customer;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Add a customer, or change one. Everybody may add, only the owner may change.
 */
class CustomerFormPage extends Component
{
    use SavesCustomerForm;

    #[Locked]
    public ?int $customerId = null;

    /** @var array<string, ?string> */
    public array $form = self::EMPTY_CUSTOMER;

    public function mount(?Customer $customer = null): void
    {
        if ($customer?->exists) {
            Gate::authorize('owner');
            $this->customerId = $customer->id;
            $this->form = $customer->only(array_keys(self::EMPTY_CUSTOMER));
        }
    }

    public function save(): void
    {
        $this->askToSaveCustomer($this->form, $this->customerId);
    }

    protected function customerSaved(Customer $customer): void
    {
        $this->savedAndOpen('people.customers.show', $customer);
    }

    public function render(): View
    {
        $back = $this->customerId === null ? route('people.customers') : route('people.customers.show', $this->customerId);

        return view('livewire.people.customer-form-page', [
            'back' => $back,
        ])->title(__($this->customerId === null ? 'people.add_customer' : 'people.change_customer'))->layoutData(['back' => $back]);
    }
}
