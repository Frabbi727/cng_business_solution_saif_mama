<?php

namespace App\Livewire\Concerns;

use App\Enums\LendingInterest;
use App\Models\Borrower;
use App\Support\Money;
use App\Support\Typed;

/**
 * The boxes of money lent. Pair with <x-lending-fields>.
 */
trait HasLendingForm
{
    use HasPaymentLines;

    protected function lineFields(): array
    {
        return ['lines'];
    }

    /**
     * @return array<string, mixed>
     */
    private function lendingOptions(): array
    {
        $id = Typed::text($this->form['borrower_id'] ?? null);
        $amount = Money::parse(Typed::text($this->form['amount'] ?? null));
        $percent = ($this->form['interest_type'] ?? null) === LendingInterest::Percent->value ? Money::parse(Typed::text($this->form['interest_value'] ?? null)) : null;

        return [
            'borrower' => ctype_digit($id) && strlen($id) < 19 ? Borrower::query()->find((int) $id) : null,
            'percentIs' => $amount === null || $percent === null ? null : Money::share($amount, $percent, '100'),
        ];
    }
}
