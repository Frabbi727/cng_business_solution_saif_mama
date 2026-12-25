<?php

namespace App\Actions\Parts;

use App\Enums\LogAction;
use App\Models\Part;
use App\Services\ActivityLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DeletePart
{
    /** PostgreSQL codes for "another row still points here". */
    private const IN_USE = ['23503', '23001'];

    public function __construct(private ActivityLogger $logger) {}

    /**
     * Delete a product nothing uses. The database refuses one that is in use.
     *
     * @throws ValidationException
     */
    public function handle(int $id): void
    {
        Gate::authorize('owner');

        try {
            DB::transaction(function () use ($id): void {
                $part = Part::query()->lockForUpdate()->findOrFail($id);
                $values = $part->logValues();
                $part->delete();
                $this->logger->record(LogAction::Deleted, $part, 'log.person.deleted', ['name' => $part->fullName()], $values);
            });
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), self::IN_USE, true)) {
                throw ValidationException::withMessages(['item' => __('settings.item_in_use')]);
            }

            throw $exception;
        }
    }
}
