<?php

namespace App\Livewire\Settings;

use App\Actions\Users\ResetUserPassword;
use App\Actions\Users\SetUserActive;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class UsersPage extends Component
{
    use ConfirmsActions, OwnerOnly;

    #[Locked]
    public ?int $resettingId = null;

    public string $newPassword = '';

    public function startReset(int $id): void
    {
        $this->closeForm();
        $this->resettingId = User::query()->findOrFail($id)->id;
    }

    public function closeForm(): void
    {
        $this->cancelConfirmation();
        $this->resetErrorBag();
        $this->reset('resettingId', 'newPassword');
    }

    public function askToToggle(int $id): void
    {
        $user = User::query()->findOrFail($id);
        $this->askToConfirm(
            __($user->is_active ? 'settings.confirm_user_off' : 'settings.confirm_user_on', ['name' => $user->name]),
            'setActive',
            [$id, ! $user->is_active],
        );
    }

    protected function setActive(int $id, bool $active): void
    {
        app(SetUserActive::class)->handle($id, $active);
        $this->notify(__('settings.saved'));
    }

    public function resetPassword(): void
    {
        $user = User::query()->findOrFail($this->resettingId);
        $this->validate(['newPassword' => User::PASSWORD_RULES], attributes: ['newPassword' => __('validation.attributes.password')]);
        $this->askToConfirm(__('settings.confirm_reset', ['name' => $user->name]), 'storePassword', [$user->id, $this->newPassword]);
    }

    protected function storePassword(int $id, #[\SensitiveParameter] string $password): void
    {
        app(ResetUserPassword::class)->handle($id, $password);
        $this->closeForm();
        $this->notify(__('settings.saved'));
    }

    public function render(): View
    {
        return view('livewire.settings.users-page', [
            'users' => User::query()->orderByDesc('is_active')->orderBy('name')->orderBy('id')->get(),
        ])->title(__('menu.settings_users'));
    }
}
