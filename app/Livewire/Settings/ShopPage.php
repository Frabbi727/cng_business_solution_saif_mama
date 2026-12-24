<?php

namespace App\Livewire\Settings;

use App\Actions\Settings\UpdateShopSettings;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\ShopSetting;
use App\Services\LogoProcessor;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class ShopPage extends Component
{
    use ConfirmsActions, OwnerOnly, WithFileUploads;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var TemporaryUploadedFile|null */
    public $logo = null;

    public function mount(): void
    {
        $this->form = ShopSetting::current()->only(['name', 'address', 'phone', 'second_phone', 'email', 'bill_footer', 'show_logo']);
    }

    public function updatedLogo(): void
    {
        $this->validateOnly('logo');
    }

    public function save(): void
    {
        $this->validate();
        $this->askToConfirm(__('settings.confirm_shop'), 'store');
    }

    protected function store(): void
    {
        $data = $this->validate()['form'];
        app(UpdateShopSettings::class)->handle($data, $this->logo);
        $this->reset('logo');
        $this->notify(__('settings.saved'));
    }

    public function askToRemoveLogo(): void
    {
        $this->askToConfirm(__('settings.confirm_remove_logo'), 'removeLogo');
    }

    protected function removeLogo(): void
    {
        app(UpdateShopSettings::class)->handle([], removeLogo: true);
        $this->notify(__('settings.saved'));
    }

    /**
     * @return array<string, list<string>>
     */
    protected function rules(): array
    {
        return [
            'form.name' => ['required', 'string', 'max:120'],
            'form.address' => ['nullable', 'string', 'max:300'],
            'form.phone' => ['nullable', 'string', 'max:30'],
            'form.second_phone' => ['nullable', 'string', 'max:30'],
            'form.email' => ['nullable', 'email', 'max:120'],
            'form.bill_footer' => ['nullable', 'string', 'max:300'],
            'form.show_logo' => ['required', 'boolean'],
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.LogoProcessor::MAX_UPLOAD_KB],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return ['logo.max' => __('settings.logo_too_large'), 'logo.mimes' => __('settings.logo_unreadable')];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return collect(array_keys($this->rules()))
            ->mapWithKeys(fn (string $key): array => [$key => __('validation.attributes.'.str_replace('form.', '', $key))])
            ->all();
    }

    public function render(): View
    {
        return view('livewire.settings.shop-page', ['settings' => ShopSetting::current()])->title(__('menu.settings_shop'));
    }
}
