<?php

namespace App\Actions\People;

use App\Exceptions\SamePhoneException;
use App\Models\Customer;
use App\Support\Nid;
use App\Support\PhoneNumber;
use App\Support\Typed;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SaveCustomer
{
    use SavesPerson;

    /**
     * Add a customer, or change the one with the given id. Only the owner changes one.
     *
     * @param  array<string, mixed>  $data  name, phone, nid, address, guarantor_name, guarantor_phone
     *
     * @throws SamePhoneException when another customer has this phone and the user has not agreed yet
     */
    public function handle(array $data, ?int $id = null, bool $acceptSamePhone = false): Customer
    {
        Gate::authorize($id === null ? 'sell' : 'owner');
        $data = $this->validate($data, $id);

        if (! $acceptSamePhone) {
            $this->askAboutSamePhone($data['phone'], $id);
        }

        try {
            return DB::transaction(fn (): Customer => $this->store(
                $id === null ? new Customer(['is_active' => true]) : Customer::query()->lockForUpdate()->findOrFail($id),
                $data,
            ));
        } catch (UniqueConstraintViolationException) {
            throw $this->nidTaken($data['nid']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, ?string>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?int $id = null): array
    {
        $clean = Validator::make([
            'name' => $this->text($data['name'] ?? null),
            'phone' => $this->phone($data['phone'] ?? null),
            'nid' => Nid::normalize(Typed::text($data['nid'] ?? null)),
            'address' => $this->text($data['address'] ?? null),
            'guarantor_name' => $this->text($data['guarantor_name'] ?? null),
            'guarantor_phone' => $this->phone($data['guarantor_phone'] ?? null),
        ], [
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'regex:'.PhoneNumber::PATTERN],
            'nid' => ['required', 'regex:'.Nid::PATTERN],
            'address' => ['nullable', 'string', 'max:200'],
            'guarantor_name' => ['nullable', 'string', 'max:80'],
            'guarantor_phone' => ['nullable', 'regex:'.PhoneNumber::PATTERN],
        ], ['nid.regex' => __('people.wrong_nid')])->validate();

        if ($this->othersWith('nid', $clean['nid'], $id) !== []) {
            throw $this->nidTaken($clean['nid']);
        }

        return $clean;
    }

    /**
     * @throws SamePhoneException
     */
    public function askAboutSamePhone(string $phone, ?int $id = null): void
    {
        $names = $this->othersWith('phone', $phone, $id);

        if ($names !== []) {
            throw new SamePhoneException($names);
        }
    }

    /**
     * @return list<string>
     */
    private function othersWith(string $column, string $value, ?int $id): array
    {
        return Customer::query()->where($column, $value)->when($id, fn ($query) => $query->whereKeyNot($id))->orderBy('id')->limit(5)->pluck('name')->all();
    }

    private function nidTaken(string $nid): ValidationException
    {
        return ValidationException::withMessages(['nid' => __('people.nid_taken', ['name' => (string) Customer::query()->where('nid', $nid)->value('name')])]);
    }
}
