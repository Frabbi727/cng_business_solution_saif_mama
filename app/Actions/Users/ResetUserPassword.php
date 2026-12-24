<?php

namespace App\Actions\Users;

use App\Enums\LogAction;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class ResetUserPassword
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * Give a user a new password and log them out everywhere, except in the browser doing this.
     */
    public function handle(int $id, #[\SensitiveParameter] string $password): void
    {
        Gate::authorize('owner');
        Validator::make(['password' => $password], ['password' => User::PASSWORD_RULES])->validate();

        DB::transaction(function () use ($id, $password): void {
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $user->password = $password;
            $user->save();
            $user->endSessions(except: session()->getId());

            $this->logger->record(LogAction::Updated, $user, 'log.user.password_reset', ['name' => $user->name]);
        });
    }
}
