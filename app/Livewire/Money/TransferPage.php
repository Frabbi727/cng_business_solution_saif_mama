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

    public function save(): void
    {
        $this->form['type'] = MoneyEntryType::Transfer->value;
        $this->askToRecord();
    }

    public function render(): View
    {
        return view('livewire.money.transfer-page', ['accounts' => $this->accountOptions()])->title(__('menu.money_transfer'));
    }
}
