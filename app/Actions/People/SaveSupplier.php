<?php

namespace App\Actions\People;

use App\Models\Supplier;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SaveSupplier
{
    use SavesPerson;

    /**
     * Add a supplier, or change the one with the given id.
     *
     * @param  array<string, mixed>  $data  name, phone, address
     */
    public function handle(array $data, ?int $id = null): Supplier
    {
        Gate::authorize('owner');
        $data = $this->validate($data);

        return DB::transaction(fn (): Supplier => $this->store(
            $id === null ? new Supplier(['is_active' => true]) : Supplier::query()->lockForUpdate()->findOrFail($id),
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
            'address' => $this->text($data['address'] ?? null),
        ], [
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['nullable', 'regex:'.PhoneNumber::PATTERN],
            'address' => ['nullable', 'string', 'max:200'],
        ])->validate();
    }
}
