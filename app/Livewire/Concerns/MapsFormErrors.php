<?php

namespace App\Livewire\Concerns;

use Illuminate\Validation\ValidationException;

/**
 * Shows an action's validation messages beside the page's form fields.
 */
trait MapsFormErrors
{
    /**
     * Messages under "item" or "user" belong to the page, not to a field.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @param  string  $form  the page property that holds the fields
     * @return T
     */
    protected function withFormErrors(callable $callback, string $form = 'form'): mixed
    {
        // Messages of an earlier try are out of date.
        $this->resetErrorBag();

        try {
            return $callback();
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(
                collect($exception->errors())
                    ->mapWithKeys(fn (array $messages, string $field): array => [in_array($field, ['item', 'user'], true) ? $field : "{$form}.{$field}" => $messages])
                    ->all(),
            );
        }
    }
}
