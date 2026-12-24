<?php

namespace App\Livewire\Settings;

use App\Actions\Users\ResetUserPassword;
use App\Actions\Users\SaveUser;
use App\Actions\Users\SetUserActive;
use App\Enums\UserRole;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class UsersPage extends Component
{
    use ConfirmsActions, OwnerOnly;

    private const EMPTY_FORM = ['name' => '', 'phone' => '', 'role' => 'salesman', 'password' => ''];

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?int $resettingId = null;

    /** @var array{name: string, phone: string, role: string, password: string} */
    public array $form = self::EMPTY_FORM;

    public string $newPassword = '';

    public function edit(int $id): void
    {
        $user = User::query()->findOrFail($id);
        $this->stop();
        $this->editingId = $id;
        $this->form = ['name' => $user->name, 'phone' => $user->phone, 'role' => $user->role->value, 'password' => ''];
    }

    public function startReset(int $id): void
    {
        $this->stop();
        $this->resettingId = User::query()->findOrFail($id)->id;
    }

    public function stop(): void
    {
        $this->cancelConfirmation();
        $this->resetErrorBag();
        $this->editingId = null;
        $this->resettingId = null;
        $this->form = self::EMPTY_FORM;
        $this->newPassword = '';
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(SaveUser::class)->validate($this->form, $this->editingId));

        $this->askToConfirm(__($this->editingId === null ? 'settings.confirm_add_user' : 'settings.confirm_change_user', [
            'name' => $data['name'],
            'role' => UserRole::from($data['role'])->label(),
        ]), 'store', [$this->form, $this->editingId]);
    }

    /**
     * @param  array{name: string, phone: string, role: string, password: string}  $form
     */
    protected function store(array $form, ?int $id): void
    {
        $this->withFormErrors(fn (): User => app(SaveUser::class)->handle($form, $id));
        $this->stop();
        $this->notify(__('settings.saved'));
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
        $this->stop();
        $this->notify(__('settings.saved'));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withFormErrors(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(
                collect($exception->errors())->mapWithKeys(fn (array $messages, string $field): array => [$field === 'user' ? 'user' : "form.{$field}" => $messages])->all(),
            );
        }
    }

    public function render(): View
    {
        return view('livewire.settings.users-page', [
            'users' => User::query()->orderByDesc('is_active')->orderBy('name')->orderBy('id')->get(),
            'roles' => collect(UserRole::cases())->mapWithKeys(fn (UserRole $role): array => [$role->value => $role->label()])->all(),
        ])->title(__('menu.settings_users'));
    }
}
