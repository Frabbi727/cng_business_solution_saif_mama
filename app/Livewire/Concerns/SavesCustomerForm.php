<?php

namespace App\Livewire\Concerns;

use App\Actions\People\SaveCustomer;
use App\Exceptions\SamePhoneException;
use App\Models\Customer;

/**
 * Asks before a customer is saved, and warns when the phone is already someone else's.
 */
trait SavesCustomerForm
{
    use ConfirmsActions, MapsFormErrors;

    private const EMPTY_CUSTOMER = ['name' => '', 'phone' => '', 'nid' => '', 'address' => '', 'guarantor_name' => '', 'guarantor_phone' => ''];

    /**
     * @param  array<string, mixed>  $form
     */
    protected function askToSaveCustomer(array $form, ?int $id = null): void
    {
        $action = app(SaveCustomer::class);
        $data = $this->withFormErrors(fn (): array => $action->validate($form, $id));

        try {
            $action->askAboutSamePhone($data['phone'], $id);
            $question = __($id === null ? 'people.confirm_add' : 'people.confirm_change', ['name' => $data['name']]);
            $this->askToConfirm($question, 'storeCustomer', [$form, $id]);
        } catch (SamePhoneException $exception) {
            $this->askToConfirm($exception->question(), 'storeCustomer', [$form, $id, true]);
        }
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function storeCustomer(array $form, ?int $id, bool $acceptSamePhone = false): void
    {
        try {
            $customer = $this->withFormErrors(fn (): Customer => app(SaveCustomer::class)->handle($form, $id, $acceptSamePhone));
        } catch (SamePhoneException $exception) {
            $this->askToConfirm($exception->question(), 'storeCustomer', [$form, $id, true]);

            return;
        }

        $this->customerSaved($customer);
        $this->notify(__('settings.saved'));
    }

    abstract protected function customerSaved(Customer $customer): void;
}
