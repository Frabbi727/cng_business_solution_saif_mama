<?php

namespace App\Actions\People;

use App\Enums\LogAction;
use App\Models\Person;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SetPersonActive
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * Switch a customer or supplier off, which hides them from new entries, or back on.
     */
    public function handle(Person $person, bool $active): void
    {
        Gate::authorize('owner');

        DB::transaction(function () use ($person, $active): void {
            $person = $person->newQuery()->lockForUpdate()->findOrFail($person->getKey());

            if ($person->is_active === $active) {
                return;
            }

            $person->update(['is_active' => $active]);
            $this->logger->record(
                LogAction::Updated, $person, $active ? 'log.person.switched_on' : 'log.person.switched_off', ['name' => $person->name],
                ['is_active' => ! $active], ['is_active' => $active],
            );
        });
    }
}
