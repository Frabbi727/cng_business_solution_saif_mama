<?php

namespace App\Actions\People;

use App\Models\Customer;
use App\Support\Choice;
use Illuminate\Validation\ValidationException;

/**
 * Reads the customer of a sale: one who is already there, or a new one typed inside the sale.
 */
trait ReadsBuyer
{
    /**
     * @param  array<string, mixed>  $data  customer_id or new_customer
     * @param  int|null  $current  the customer of the sale being corrected
     * @return array{array{customer_id: ?int, new_customer: ?array<string, mixed>}, array<string, string>} values and messages
     */
    private function readBuyer(array $data, bool $isNewSale, ?int $current = null): array
    {
        $isTyped = is_array($data['new_customer'] ?? null);
        $newCustomer = null;
        $errors = [];

        if ($isNewSale && $isTyped) {
            try {
                $newCustomer = $this->customers->validate($data['new_customer']);
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $field => $messages) {
                    $errors["new_customer.{$field}"] = $messages[0];
                }
            }
        }

        return [['customer_id' => $isTyped ? null : Choice::active(Customer::query(), $data['customer_id'] ?? null, $current), 'new_customer' => $newCustomer], $errors];
    }
}
