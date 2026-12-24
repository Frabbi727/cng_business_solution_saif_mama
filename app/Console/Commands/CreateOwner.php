<?php

namespace App\Console\Commands;

use App\Enums\LogAction;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\BanglaText;
use App\Support\PhoneNumber;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('shop:create-owner')]
#[Description('Create an owner (super_admin) account')]
class CreateOwner extends Command
{
    public function handle(ActivityLogger $logger): int
    {
        $name = trim(BanglaText::normalize((string) $this->ask('Name')));
        $phone = PhoneNumber::normalize((string) $this->ask('Mobile number'));
        $password = (string) $this->secret('Password (at least 8 characters)');
        $again = (string) $this->secret('Type the password again');

        $problem = match (true) {
            $name === '' => 'The name is empty.',
            ! PhoneNumber::isValid($phone) => 'That is not a Bangladeshi mobile number.',
            User::where('phone', $phone)->exists() => 'That mobile number already has an account.',
            mb_strlen($password) < 8 => 'The password needs at least 8 characters.',
            $password !== $again => 'The two passwords are different.',
            default => null,
        };

        if ($problem !== null) {
            $this->error($problem);

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $phone, $password, $logger): void {
            $owner = new User(['name' => $name, 'phone' => $phone, 'password' => $password]);
            $owner->role = UserRole::SuperAdmin;
            $owner->save();

            $logger->record(LogAction::Created, $owner, 'log.user.created', ['name' => $name], [], [
                'name' => $name, 'phone' => $phone, 'role' => $owner->role->value,
            ]);
        });

        $this->info('Owner account created. You can log in now.');

        return self::SUCCESS;
    }
}
