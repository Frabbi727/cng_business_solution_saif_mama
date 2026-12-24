<?php

namespace App\Actions\Lists;

use App\Enums\ListType;
use App\Enums\LogAction;
use App\Models\ListItem;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ToggleListItem
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * Switch an item off, which hides it from new entries, or back on.
     */
    public function handle(ListType $list, int $id): ListItem
    {
        Gate::authorize('owner');

        return DB::transaction(function () use ($list, $id): ListItem {
            $item = $list->model()::query()->lockForUpdate()->findOrFail($id);
            $wasActive = $item->is_active;
            $item->update(['is_active' => ! $wasActive]);

            $this->logger->record(
                LogAction::Updated,
                $item,
                $wasActive ? 'log.list.switched_off' : 'log.list.switched_on',
                ['list' => 'trans:'.$list->labelKey(), 'name' => $item->name],
                ['is_active' => $wasActive],
                ['is_active' => ! $wasActive],
            );

            return $item;
        });
    }
}
