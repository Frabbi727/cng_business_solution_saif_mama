<?php

namespace App\Livewire\Concerns;

use App\Exceptions\BelowZeroException;
use App\Exceptions\RequestAlreadySavedException;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * Saves a new document once, however often Save is tapped.
 */
trait SavesOnce
{
    use ConfirmsActions, MapsFormErrors;

    /** One id per document, so a repeated tap cannot save it twice. */
    #[Locked]
    public string $requestId = '';

    protected function startRequest(): void
    {
        $this->requestId = (string) Str::uuid();
    }

    /**
     * Run the save. Null when there is a question first, or when an earlier tap had already saved something else.
     *
     * @param  Closure(): Model  $save
     * @param  string  $method  the page method to call again when the owner accepts an account below zero
     * @param  list<mixed>  $arguments  for that method
     */
    protected function saveOnce(Closure $save, string $method, array $arguments): ?Model
    {
        try {
            return $this->withFormErrors($save);
        } catch (BelowZeroException $exception) {
            $this->askToConfirm($exception->question(), $method, $arguments);
        } catch (RequestAlreadySavedException) {
            $this->startRequest();
            $this->addError('item', __('money.saved_before'));
        }

        return null;
    }
}
