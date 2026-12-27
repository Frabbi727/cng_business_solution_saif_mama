<?php

namespace App\Livewire\Money;

use App\Enums\MoneyEntryType;
use App\Livewire\Concerns\RecordsMoneyEntry;
use App\Support\Typed;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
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
        $types = array_values(array_filter(MoneyEntryType::cases(), fn (MoneyEntryType $type): bool => $type !== MoneyEntryType::Transfer));
        [$in, $out] = collect($types)->partition(fn (MoneyEntryType $type): bool => $type->comesIn())
            ->map(fn (Collection $types): array => $types->mapWithKeys(fn (MoneyEntryType $type): array => [$type->value => $type->label()])->all());

        return view('livewire.money.owner-money-page', [
            'in' => $in,
            'out' => $out,
            'comesIn' => MoneyEntryType::tryFrom(Typed::text($this->form['type'] ?? null))?->comesIn(),
            'entries' => $this->entryHistory($types),
            'accounts' => $this->accountOptions(),
        ])->title(__('menu.money_owner'));
    }
}
