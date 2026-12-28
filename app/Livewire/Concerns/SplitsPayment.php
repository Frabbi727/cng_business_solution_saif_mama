<?php

namespace App\Livewire\Concerns;

use App\Support\Money;
use App\Support\Typed;

/**
 * A payment of principal and interest in the form. Suggests the split, and lets one part follow the other.
 */
trait SplitsPayment
{
    /** Whether the owner wrote the split. Then only a new amount changes it. */
    public bool $hasTypedSplit = false;

    /**
     * @return array{principal: string, interest: string}|null null when nothing can be suggested
     */
    abstract protected function suggestedSplit(string $amount): ?array;

    public function updatedForm(mixed $typed, ?string $key = null): void
    {
        $amount = Money::parse(Typed::text($this->form['amount'] ?? null));

        if ($amount === null) {
            return;
        }

        if (in_array($key, ['amount', 'lending_id'], true) || ($key === 'date' && ! $this->hasTypedSplit)) {
            $split = $this->suggestedSplit($amount);

            if ($split === null) {
                $this->follow('interest', $amount);
            } else {
                $this->form = [...$this->form, ...$split];
                $this->hasTypedSplit = false;
            }
        } elseif ($key === 'principal' || $key === 'interest') {
            $this->hasTypedSplit = true;
            $this->follow($key, $amount);
        }
    }

    /**
     * Make the other part the rest of the amount.
     */
    private function follow(string $part, string $amount): void
    {
        $value = Money::parseOrZero(Typed::text($this->form[$part] ?? null));

        if ($value !== null && Money::compare($value, $amount) <= 0) {
            $this->form[$part === 'principal' ? 'interest' : 'principal'] = Money::sub($amount, $value);
        }
    }
}
