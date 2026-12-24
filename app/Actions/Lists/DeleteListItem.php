<?php

namespace App\Actions\Lists;

use App\Enums\ListType;
use App\Enums\LogAction;
use App\Services\ActivityLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DeleteListItem
{
    /** PostgreSQL codes for "another row still points here". */
    private const IN_USE = ['23503', '23001'];

    public function __construct(private ActivityLogger $logger) {}

    /**
     * Delete an item nothing uses. The database refuses one that is in use.
     */
    public function handle(ListType $list, int $id): void
    {
        Gate::authorize('owner');

        try {
            DB::transaction(function () use ($list, $id): void {
                $item = $list->model()::query()->lockForUpdate()->findOrFail($id);
                $item->refuseIfProtected();
                $old = Arr::except($item->attributesToArray(), ['id', 'account_id', 'is_system', 'created_at', 'updated_at']);
                $item->delete();

                $this->logger->record(LogAction::Deleted, $item, 'log.list.deleted', [
                    'list' => 'trans:'.$list->labelKey(), 'name' => $item->name,
                ], $old);
            });
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), self::IN_USE, true)) {
                throw ValidationException::withMessages(['item' => __('settings.item_in_use')]);
            }

            throw $exception;
        }
    }
}
