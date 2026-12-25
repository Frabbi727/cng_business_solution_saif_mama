<?php

namespace App\Actions\Parts;

use App\Enums\LogAction;
use App\Models\Part;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SetPartActive
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * Switch a product off, which hides it from new entries, or back on.
     */
    public function handle(int $id, bool $active): void
    {
        Gate::authorize('owner');

        DB::transaction(function () use ($id, $active): void {
            $part = Part::query()->lockForUpdate()->findOrFail($id);

            if ($part->is_active === $active) {
                return;
            }

            $part->update(['is_active' => $active]);
            $this->logger->record(
                LogAction::Updated, $part, $active ? 'log.person.switched_on' : 'log.person.switched_off', ['name' => $part->fullName()],
                ['is_active' => ! $active], ['is_active' => $active],
            );
        });
    }
}
