<?php

namespace App\Livewire\Concerns;

use App\Models\Customer;
use App\Support\Typed;

/**
 * Chooses the customer of a sale, or types a new one. Pair with <x-customer-picker>.
 */
trait PicksCustomer
{
    public string $customerSearch = '';

    public function chooseCustomer(int $id): void
    {
        $this->form['customer_id'] = (string) $id;
        $this->form['new_customer'] = null;
        $this->customerSearch = '';
        $this->resetErrorBag('form.customer_id');
    }

    public function changeCustomer(): void
    {
        $this->form['customer_id'] = '';
        $this->form['new_customer'] = null;
    }

    public function startCustomer(): void
    {
        $this->form['customer_id'] = '';
        $this->form['new_customer'] = ['name' => '', 'phone' => '', 'nid' => '', 'address' => '', 'guarantor_name' => '', 'guarantor_phone' => ''];
    }

    /**
     * @return array<string, mixed>
     */
    private function customerOptions(): array
    {
        $id = Typed::text($this->form['customer_id'] ?? null);

        return [
            'customer' => ctype_digit($id) && strlen($id) < 19 ? Customer::query()->find((int) $id) : null,
            'customers' => trim($this->customerSearch) === '' ? collect() : Customer::query()->active()->search($this->customerSearch)->orderBy('name')->limit(8)->get(),
        ];
    }
}
