<?php

namespace App\Livewire\Money;

use App\Enums\MoneyEntryType;
use App\Livewire\Concerns\RecordsMoneyEntry;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class OwnerMoneyPage extends Component
{
    use RecordsMoneyEntry;

    public function mount(): void
    {
        $this->startEntry(MoneyEntryType::OwnerOut);
    }

    public function save(): void
    {
        if (($this->form['type'] ?? null) === MoneyEntryType::Transfer->value) {
            throw ValidationException::withMessages(['form.type' => __('money.choose_type')]);
        }

        $this->askToRecord();
    }

    public function render(): View
    {
        return view('livewire.money.owner-money-page', [
            'types' => array_filter(MoneyEntryType::cases(), fn (MoneyEntryType $type): bool => $type !== MoneyEntryType::Transfer),
            'accounts' => $this->accountOptions(),
        ])->title(__('menu.money_owner'));
    }
}
