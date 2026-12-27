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

    /** @var array{title: string, warnings: list<string>, facts: list<array{label: string, value: string}>, items: list<array{name: string, detail: string, discount: ?string, total: string, tone?: string}>, sums: list<array{label: string, value: string, tone: string, detail?: ?string, part?: ?string}>, bar?: array<string, string>, route?: array{from: string, to: string, amount: string}, footnote?: ?string, confirm: string}|null */
    #[Locked]
    public ?array $confirmReview = null;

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
        $this->confirmReview = null;
        $this->confirmMessage = $message;
        $this->confirmAction = $action;
        $this->confirmArguments = $arguments;
        $this->confirmToken = Str::random(16);
    }

    /**
     * Ask with the whole transaction on the screen instead of one sentence.
     *
     * @param  array{title: string, warnings: list<string>, facts: list<array{label: string, value: string}>, items: list<array{name: string, detail: string, discount: ?string, total: string, tone?: string}>, sums: list<array{label: string, value: string, tone: string, detail?: ?string, part?: ?string}>, bar?: array<string, string>, route?: array{from: string, to: string, amount: string}, footnote?: ?string, confirm: string}  $review
     * @param  list<mixed>  $arguments
     */
    protected function askToReview(array $review, string $action, array $arguments = []): void
    {
        $this->askToConfirm('', $action, $arguments);
        $this->confirmMessage = null;
        $this->confirmReview = $review;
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
        $this->reset('confirmMessage', 'confirmReview', 'confirmAction', 'confirmArguments', 'confirmToken');
    }

    /**
     * Leave the form, and say on the next page that it is saved.
     */
    protected function savedAndOpen(string $route, mixed $parameters = []): void
    {
        session()->flash('toast', __('settings.saved'));
        $this->redirectRoute($route, $parameters, navigate: true);
    }

    protected function notify(string $message): void
    {
        $this->dispatch('toast', message: $message);
    }
}
