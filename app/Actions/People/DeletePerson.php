<?php

namespace App\Actions\People;

use App\Enums\LogAction;
use App\Models\Person;
use App\Services\ActivityLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DeletePerson
{
    /** PostgreSQL codes for "another row still points here". */
    private const IN_USE = ['23503', '23001'];

    public function __construct(private ActivityLogger $logger) {}

    /**
     * Delete a customer or supplier nothing uses. The database refuses one that is in use.
     */
    public function handle(Person $person): void
    {
        Gate::authorize('owner');

        try {
            DB::transaction(function () use ($person): void {
                $person = $person->newQuery()->lockForUpdate()->findOrFail($person->getKey());
                $person->delete();
                $this->logger->record(
                    LogAction::Deleted, $person, 'log.person.deleted', ['name' => $person->name],
                    array_filter(Arr::except($person->attributesToArray(), ['id', 'created_at', 'updated_at']), fn (mixed $value): bool => $value !== null),
                );
            });
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), self::IN_USE, true)) {
                throw ValidationException::withMessages(['item' => __('people.in_use')]);
            }

            throw $exception;
        }
    }
}
