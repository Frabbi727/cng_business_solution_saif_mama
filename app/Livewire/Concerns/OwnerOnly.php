<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\Gate;

/**
 * Checks on every request, so a page left open stops working when the role changes.
 */
trait OwnerOnly
{
    public function bootOwnerOnly(): void
    {
        Gate::authorize('owner');
    }
}
