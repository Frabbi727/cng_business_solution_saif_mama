<?php

namespace App\Livewire\Concerns;

use Livewire\Attributes\Locked;

/**
 * Opens the form of an item over its list. Pair with the form-dialog component.
 */
trait UsesFormDialog
{
    #[Locked]
    public bool $isFormOpen = false;

    public function openForm(): void
    {
        $this->isFormOpen = true;
    }

    public function closeForm(): void
    {
        $this->isFormOpen = false;
        $this->reset('form');
        $this->resetValidation();
    }
}
