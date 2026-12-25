<?php

namespace App\Actions\People;

use App\Models\Staff;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SaveStaff
{
    use SavesPerson;

    /**
     * Add someone who works in the shop, or change the one with the given id.
     *
     * @param  array<string, mixed>  $data  name, phone
     */
    public function handle(array $data, ?int $id = null): Staff
    {
        Gate::authorize('owner');
        $data = $this->validate($data);

        return DB::transaction(fn (): Staff => $this->store(
            $id === null ? new Staff(['is_active' => true]) : Staff::query()->lockForUpdate()->findOrFail($id),
            $data,
        ));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, ?string>
     *
     * @throws ValidationException
     */
    public function validate(array $data): array
    {
        return Validator::make([
            'name' => $this->text($data['name'] ?? null),
            'phone' => $this->phone($data['phone'] ?? null),
        ], [
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['nullable', 'regex:'.PhoneNumber::PATTERN],
        ])->validate();
    }
}
