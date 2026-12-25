<div class="flex flex-col gap-4">
    <x-filter-bar :preset="$preset" :error="$dateError">
        <x-field name="userId" :label="__('filters.user')" :options="$users" wire:model.live="userId" />
        <x-field name="action" :label="__('filters.action')" :options="$actions" wire:model.live="action" />
        <x-field name="itemType" :label="__('filters.item')" :options="$itemTypes" wire:model.live="itemType" />
        <x-field name="search" type="search" :label="__('filters.search')" wire:model.live.debounce.300ms="search" />
    </x-filter-bar>
    <x-card>
        @if ($logs->isEmpty())
            <x-empty>{{ __('filters.no_rows') }}</x-empty>
        @else
            <p class="mb-2 text-sm text-mute">{{ __('filters.open_hint') }}</p>
            <x-activity-rows :$logs />
        @endif
        {{ $logs->links('components.pagination') }}
    </x-card>
</div>
