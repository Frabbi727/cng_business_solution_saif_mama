<?php

namespace App\Livewire\Settings;

use App\Actions\Settings\UpdateShopSettings;
use App\Enums\InterestMode;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\MapsFormErrors;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\ShopSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

class MoneyRulesPage extends Component
{
    use ConfirmsActions, MapsFormErrors, OwnerOnly;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        $settings = ShopSetting::current();
        $this->form = [
            'interest_rate' => $settings->interest_rate,
            'interest_mode' => $settings->interest_mode->value,
            'parts_credit_allowed' => $settings->parts_credit_allowed,
            'sells_spare_parts' => $settings->sells_spare_parts,
        ];
    }

    public function save(): void
    {
        $this->validate();
        $this->askToConfirm(__('settings.confirm_money'), 'store');
    }

    protected function store(): void
    {
        $form = $this->validate()['form'];
        $this->withFormErrors(fn () => app(UpdateShopSettings::class)->handle($form));
        $this->notify(__('settings.saved'));
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'form.interest_rate' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            'form.interest_mode' => ['required', Rule::enum(InterestMode::class)],
            'form.parts_credit_allowed' => ['required', 'boolean'],
            'form.sells_spare_parts' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'form.interest_rate' => __('validation.attributes.interest_rate'),
            'form.interest_mode' => __('validation.attributes.interest_mode'),
            'form.parts_credit_allowed' => __('validation.attributes.parts_credit_allowed'),
        ];
    }

    public function render(): View
    {
        return view('livewire.settings.money-rules-page', [
            'modes' => collect(InterestMode::cases())->mapWithKeys(fn (InterestMode $mode): array => [$mode->value => $mode->label()])->all(),
        ])->title(__('menu.settings_money'));
    }
}
