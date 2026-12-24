<?php

namespace Database\Seeders;

use App\Enums\LogAction;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\PhoneNumber;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Creates the first owner from .env. Does nothing once an owner exists.
 */
class OwnerSeeder extends Seeder
{
    public function run(ActivityLogger $logger): void
    {
        ['name' => $name, 'phone' => $phone, 'password' => $password] = config('shop.owner');
        $phone = PhoneNumber::normalize((string) $phone);

        if (User::query()->where('role', UserRole::SuperAdmin)->exists()) {
            return;
        }

        if (! PhoneNumber::isValid($phone) || mb_strlen((string) $password) < 8) {
            $this->command?->warn('No owner created: set OWNER_PHONE and OWNER_PASSWORD (8 or more characters) in .env.');

            return;
        }

        DB::transaction(function () use ($name, $phone, $password, $logger): void {
            $owner = new User(['name' => $name, 'phone' => $phone, 'password' => $password]);
            $owner->role = UserRole::SuperAdmin;
            $owner->save();

            $logger->record(LogAction::Created, $owner, 'log.user.created', ['name' => $name], [], [
                'name' => $name, 'phone' => $phone, 'role' => $owner->role->value,
            ]);
        });
    }
}
