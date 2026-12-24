<div class="flex flex-col gap-4">
    <x-filter-bar :$preset :error="$dateError">
        <x-field name="search" type="search" :label="__('cng.search_contract')" wire:model.live.debounce.300ms="search" />
        <x-field name="status" :label="__('cng.status')" :options="$statuses" wire:model.live="status" />
    </x-filter-bar>
    <x-card>
        <dl class="mb-2 flex flex-wrap gap-6">
            <div><dt class="text-sm text-mute">{{ __('menu.cng_contracts') }}</dt><dd class="text-2xl font-bold tabular-nums">{{ $contracts->total() }}</dd></div>
            @if ($total !== null)<x-amount :label="__('people.total_baki')" :value="$total" class="text-2xl" />@endif
        </dl>
        <x-contract-list :$contracts :$sums />
        {{ $contracts->links('components.pagination') }}
    </x-card>
</div>
