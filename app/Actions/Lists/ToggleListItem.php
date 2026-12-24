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
    public function handle(ListType $list, int $id, bool $active): ListItem
    {
        Gate::authorize('owner');

        return DB::transaction(function () use ($list, $id, $active): ListItem {
            $item = $list->model()::query()->lockForUpdate()->findOrFail($id);
            $item->refuseIfProtected();

            if ($item->is_active === $active) {
                return $item;
            }

            $item->update(['is_active' => $active]);

            $this->logger->record(
                LogAction::Updated,
                $item,
                $active ? 'log.list.switched_on' : 'log.list.switched_off',
                ['list' => 'trans:'.$list->labelKey(), 'name' => $item->name],
                ['is_active' => ! $active],
                ['is_active' => $active],
            );

            return $item;
        });
    }
}
