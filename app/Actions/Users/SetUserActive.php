<?php

namespace App\Actions\Users;

use App\Enums\LogAction;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SetUserActive
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * Switch a user on, or off. Switching off also logs them out everywhere.
     */
    public function handle(int $id, bool $active): void
    {
        Gate::authorize('owner');

        DB::transaction(function () use ($id, $active): void {
            if (! $active) {
                User::refuseIfLastOwner($id);
            }

            $user = User::query()->lockForUpdate()->findOrFail($id);

            if ($user->is_active === $active) {
                return;
            }

            $user->is_active = $active;
            $user->save();

            if (! $active) {
                $user->endSessions();
            }

            $this->logger->record(
                LogAction::Updated,
                $user,
                $active ? 'log.user.switched_on' : 'log.user.switched_off',
                ['name' => $user->name],
                ['is_active' => ! $active],
                ['is_active' => $active],
            );
        });
    }
}
