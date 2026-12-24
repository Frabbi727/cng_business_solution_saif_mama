<?php

namespace App\Actions\Users;

use App\Enums\LogAction;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\BanglaText;
use App\Support\PhoneNumber;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveUser
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * Add a user, or change the one with the given id. A password is only used for a new user.
     *
     * @param  array{name: string, phone: string, role: string, password?: string}  $data
     */
    public function handle(array $data, ?int $id = null): User
    {
        Gate::authorize('owner');

        $data = $this->validate($data, $id);

        return DB::transaction(function () use ($data, $id): User {
            if ($id !== null && $data['role'] !== UserRole::SuperAdmin->value) {
                User::refuseIfLastOwner($id);
            }

            $user = $id === null ? new User(['password' => $data['password']]) : User::query()->lockForUpdate()->findOrFail($id);
            $before = $id === null ? [] : $user->attributesToArray();
            $user->fill(Arr::only($data, ['name', 'phone']));
            $user->role = UserRole::from($data['role']);
            $changed = array_diff(array_keys($user->getDirty()), ['password']);

            if ($changed === []) {
                return $user;
            }

            $user->save();
            $this->logger->record(
                $id === null ? LogAction::Created : LogAction::Updated,
                $user,
                $id === null ? 'log.user.created' : 'log.user.updated',
                ['name' => $user->name],
                Arr::only($before, $changed),
                Arr::only($user->attributesToArray(), $changed),
            );

            return $user;
        });
    }

    /**
     * Check the details and return them with the name trimmed and the number in one form.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?int $id = null): array
    {
        $data['name'] = trim(BanglaText::normalize((string) ($data['name'] ?? '')));
        $data['phone'] = PhoneNumber::normalize((string) ($data['phone'] ?? ''));

        return Validator::make($data, [
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'regex:'.PhoneNumber::PATTERN, Rule::unique('users')->ignore($id)],
            'role' => ['required', Rule::enum(UserRole::class)],
            'password' => $id === null ? User::PASSWORD_RULES : ['exclude'],
        ], ['phone.regex' => __('auth.phone')])->validate();
    }
}
