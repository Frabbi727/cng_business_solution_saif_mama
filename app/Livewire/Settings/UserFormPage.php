<?php

namespace App\Livewire\Settings;

use App\Actions\Users\SaveUser;
use App\Enums\UserRole;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\MapsFormErrors;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Add a user, or change one. A password is changed from the list.
 */
class UserFormPage extends Component
{
    use ConfirmsActions, MapsFormErrors, OwnerOnly;

    #[Locked]
    public ?int $userId = null;

    /** @var array{name: string, phone: string, role: string, password: string} */
    public array $form = ['name' => '', 'phone' => '', 'role' => 'salesman', 'password' => ''];

    public function mount(?User $user = null): void
    {
        if ($user?->exists) {
            $this->userId = $user->id;
            $this->form = ['name' => $user->name, 'phone' => $user->phone, 'role' => $user->role->value, 'password' => ''];
        }
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(SaveUser::class)->validate($this->form, $this->userId));

        $this->askToConfirm(__($this->userId === null ? 'settings.confirm_add_user' : 'settings.confirm_change_user', [
            'name' => $data['name'],
            'role' => UserRole::from($data['role'])->label(),
        ]), 'store', [$this->form]);
    }

    /**
     * @param  array{name: string, phone: string, role: string, password: string}  $form
     */
    protected function store(array $form): void
    {
        $this->withFormErrors(fn (): User => app(SaveUser::class)->handle($form, $this->userId));
        $this->reset('form');
        $this->savedAndOpen('settings.users');
    }

    public function render(): View
    {
        return view('livewire.settings.user-form-page', [
            'roles' => collect(UserRole::cases())->mapWithKeys(fn (UserRole $role): array => [$role->value => $role->label()])->all(),
        ])->title(__($this->userId === null ? 'settings.add_user' : 'settings.change_user'))->layoutData(['back' => route('settings.users')]);
    }
}
