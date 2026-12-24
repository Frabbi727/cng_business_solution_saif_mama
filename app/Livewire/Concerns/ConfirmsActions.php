<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Str;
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

    /** Names the question on the screen, so a tap can only answer the question it was meant for. */
    #[Locked]
    public string $confirmToken = '';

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
        $this->confirmToken = Str::random(16);
    }

    public function confirmed(string $token): void
    {
        // A second tap on a slow connection arrives after the next question is already up.
        if ($token !== $this->confirmToken) {
            return;
        }

        $action = $this->confirmAction;
        $arguments = $this->confirmArguments;
        $this->cancelConfirmation();

        if ($action !== null) {
            $this->{$action}(...$arguments);
        }
    }

    public function cancelConfirmation(): void
    {
        $this->reset('confirmMessage', 'confirmAction', 'confirmArguments', 'confirmToken');
    }

    protected function notify(string $message): void
    {
        $this->dispatch('toast', message: $message);
    }
}
