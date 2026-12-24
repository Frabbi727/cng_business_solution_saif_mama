<?php

namespace App\Actions\Money;

use App\Enums\LogAction;
use App\Enums\MoneyAccountType;
use App\Models\MoneyAccount;
use App\Services\ActivityLogger;
use App\Support\BanglaText;
use App\Support\Typed;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveMoneyAccount
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * Add a money account, or change the one with the given id. The type of an existing account stays.
     *
     * @param  array{name: string, type: string, bank_name?: ?string, branch?: ?string, account_number?: ?string}  $data
     */
    public function handle(array $data, ?int $id = null): MoneyAccount
    {
        Gate::authorize('owner');

        if ($id !== null) {
            $data['type'] = MoneyAccount::query()->findOrFail($id)->type->value;
        }

        $data = $this->validate($data);

        try {
            return DB::transaction(function () use ($data, $id): MoneyAccount {
                $account = $id === null ? new MoneyAccount(['is_active' => true]) : MoneyAccount::query()->lockForUpdate()->findOrFail($id);
                $before = $account->attributesToArray();
                $account->fill($data);
                $changed = array_diff(array_keys($account->getDirty()), ['is_active']);

                if ($changed === []) {
                    return $account;
                }

                $account->save();
                $this->logger->record(
                    $id === null ? LogAction::Created : LogAction::Updated,
                    $account,
                    $id === null ? 'log.money_account.created' : 'log.money_account.updated',
                    ['name' => $account->name],
                    $id === null ? [] : Arr::only($before, $changed),
                    array_filter(Arr::only($account->attributesToArray(), $changed), fn (mixed $value): bool => $id !== null || $value !== null),
                );

                return $account;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('validation.unique', ['attribute' => __('validation.attributes.name')])]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data): array
    {
        $isBank = ($data['type'] ?? null) === MoneyAccountType::Bank->value;
        $clean = fn (string $field): ?string => Str::squish(BanglaText::normalize(Typed::text($data[$field] ?? null))) ?: null;

        return Validator::make([
            'name' => $clean('name'),
            'type' => $data['type'] ?? null,
            'bank_name' => $isBank ? $clean('bank_name') : null,
            'branch' => $isBank ? $clean('branch') : null,
            'account_number' => ($data['type'] ?? null) === MoneyAccountType::Cash->value ? null : $clean('account_number'),
        ], [
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::enum(MoneyAccountType::class)],
            'bank_name' => [$isBank ? 'required' : 'nullable', 'string', 'max:80'],
            'branch' => ['nullable', 'string', 'max:80'],
            'account_number' => ['nullable', 'string', 'max:40'],
        ])->validate();
    }
}
