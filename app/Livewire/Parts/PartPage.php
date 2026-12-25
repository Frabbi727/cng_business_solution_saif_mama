<?php

namespace App\Livewire\Parts;

use App\Actions\Parts\DeletePart;
use App\Actions\Parts\SavePart;
use App\Actions\Parts\SetPartActive;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\HasPartForm;
use App\Livewire\Concerns\MapsFormErrors;
use App\Models\Part;
use App\Support\Quantity;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class PartPage extends Component
{
    use ConfirmsActions, HasPartForm, MapsFormErrors;

    #[Locked]
    public Part $part;

    #[Locked]
    public bool $isEditing = false;

    public function edit(): void
    {
        Gate::authorize('owner');
        $this->form = array_map(strval(...), $this->part->only(array_keys(self::EMPTY_PART)));
        $this->form['min_stock'] = Quantity::format($this->part->min_stock);
        $this->isEditing = true;
    }

    public function stop(): void
    {
        $this->cancelConfirmation();
        $this->resetErrorBag();
        $this->reset('isEditing', 'form');
    }

    public function save(): void
    {
        Gate::authorize('owner');
        $this->withFormErrors(fn (): array => app(SavePart::class)->validate($this->form, $this->part->id));
        $this->askToConfirm(__('people.confirm_change', ['name' => $this->part->fullName()]), 'store', [$this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(array $form): void
    {
        $this->part = $this->withFormErrors(fn (): Part => app(SavePart::class)->handle($form, $this->part->id));
        $this->stop();
        $this->notify(__('settings.saved'));
    }

    public function askToToggle(): void
    {
        Gate::authorize('owner');
        $this->askToConfirm(
            __($this->part->is_active ? 'settings.confirm_switch_off' : 'settings.confirm_switch_on', ['name' => $this->part->fullName()]),
            'setActive', [! $this->part->is_active],
        );
    }

    protected function setActive(bool $active): void
    {
        app(SetPartActive::class)->handle($this->part->id, $active);
        $this->part->refresh();
        $this->notify(__('settings.saved'));
    }

    public function askToDelete(): void
    {
        Gate::authorize('owner');
        $this->askToConfirm(__('people.confirm_delete', ['name' => $this->part->fullName()]), 'delete');
    }

    protected function delete(): void
    {
        app(DeletePart::class)->handle($this->part->id);
        $this->redirectRoute('parts.stock', navigate: true);
    }

    public function render(): View
    {
        $this->part->loadMissing(['category.parent', 'brand', 'unit']);

        return view('livewire.parts.part-page', [
            'choices' => $this->isEditing ? $this->partChoices($this->part) : null,
        ])->title($this->part->fullName());
    }
}
