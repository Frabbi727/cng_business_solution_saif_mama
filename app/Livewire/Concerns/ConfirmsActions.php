<?php

namespace App\Livewire\Concerns;

use Livewire\Attributes\Locked;

/**
 * Shows one plain sentence and runs the action only after the user agrees.
 *
 * The action should be a protected method, so the browser cannot call it without the question.
 */
trait ConfirmsActions
{
    #[Locked]
    public ?string $confirmMessage = null;

    #[Locked]
    public ?string $confirmAction = null;

    /** @var list<mixed> */
    #[Locked]
    public array $confirmArguments = [];

    /**
     * @param  list<mixed>  $arguments
     */
    protected function askToConfirm(string $message, string $action, array $arguments = []): void
    {
        $this->confirmMessage = $message;
        $this->confirmAction = $action;
        $this->confirmArguments = $arguments;
    }

    public function confirmed(): void
    {
        $action = $this->confirmAction;
        $arguments = $this->confirmArguments;
        $this->cancelConfirmation();

        if ($action !== null) {
            $this->{$action}(...$arguments);
        }
    }

    public function cancelConfirmation(): void
    {
        $this->reset('confirmMessage', 'confirmAction', 'confirmArguments');
    }

    protected function notify(string $message): void
    {
        $this->dispatch('toast', message: $message);
    }
}
