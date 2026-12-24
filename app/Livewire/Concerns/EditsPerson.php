<?php

namespace App\Livewire\Concerns;

use App\Actions\People\DeletePerson;
use App\Actions\People\SetPersonActive;
use App\Models\Person;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

/**
 * Change, switch off and delete on the page of one customer or supplier.
 */
trait EditsPerson
{
    use ConfirmsActions, MapsFormErrors;

    #[Locked]
    public bool $isEditing = false;

    /** @var array<string, ?string> */
    public array $form = [];

    abstract protected function person(): Person;

    /**
     * The route of the list this person is on.
     */
    abstract protected function listRoute(): string;

    /**
     * @return list<string>
     */
    abstract protected function fields(): array;

    public function edit(): void
    {
        Gate::authorize('owner');
        $this->form = $this->person()->only($this->fields());
        $this->isEditing = true;
    }

    public function stop(): void
    {
        $this->cancelConfirmation();
        $this->resetErrorBag();
        $this->reset('isEditing', 'form');
    }

    public function askToToggle(): void
    {
        Gate::authorize('owner');
        $person = $this->person();
        $this->askToConfirm(
            __($person->is_active ? 'settings.confirm_switch_off' : 'settings.confirm_switch_on', ['name' => $person->name]),
            'setActive',
            [! $person->is_active],
        );
    }

    protected function setActive(bool $active): void
    {
        app(SetPersonActive::class)->handle($this->person(), $active);
        $this->person()->refresh();
        $this->notify(__('settings.saved'));
    }

    public function askToDelete(): void
    {
        Gate::authorize('owner');
        $this->askToConfirm(__('people.confirm_delete', ['name' => $this->person()->name]), 'delete');
    }

    protected function delete(): void
    {
        app(DeletePerson::class)->handle($this->person());
        $this->redirectRoute($this->listRoute(), navigate: true);
    }
}
