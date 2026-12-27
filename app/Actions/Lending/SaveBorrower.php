<?php

namespace App\Actions\Lending;

use App\Actions\People\SavesPerson;
use App\Models\Borrower;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SaveBorrower
{
    use SavesPerson;

    /**
     * Add a borrower, or change the one with the given id.
     *
     * @param  array<string, mixed>  $data  name, phone, note
     */
    public function handle(array $data, ?int $id = null): Borrower
    {
        Gate::authorize('owner');
        $data = $this->validate($data);

        return DB::transaction(fn (): Borrower => $this->store($id === null ? new Borrower : Borrower::query()->lockForUpdate()->findOrFail($id), $data));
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
            'note' => $this->text($data['note'] ?? null),
        ], [
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['nullable', 'regex:'.PhoneNumber::PATTERN],
            'note' => ['nullable', 'string', 'max:300'],
        ])->validate();
    }
}
