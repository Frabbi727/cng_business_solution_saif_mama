<?php

namespace App\Livewire\Money;

use App\Enums\MoneyEntryType;
use App\Livewire\Concerns\RecordsMoneyEntry;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class TransferPage extends Component
{
    use RecordsMoneyEntry;

    public function mount(): void
    {
        $this->startEntry(MoneyEntryType::Transfer);
    }

    /**
     * The account the money leaves is not offered as the one it goes to.
     */
    public function updatedForm(mixed $value, ?string $field = null): void
    {
        if ($field === 'money_account_id' && $value === ($this->form['to_money_account_id'] ?? null)) {
            $this->form['to_money_account_id'] = '';
        }
    }

    public function save(): void
    {
        $this->form['type'] = MoneyEntryType::Transfer->value;
        $this->askToRecord();
    }

    public function render(): View
    {
        return view('livewire.money.transfer-page', [
            'accounts' => $this->accountOptions(),
            'entries' => $this->entryHistory([MoneyEntryType::Transfer]),
        ])->title(__('menu.money_transfer'));
    }
}
