<div class="flex flex-col gap-4">
    <x-filter-bar :$preset :error="$dateError">
        <x-field name="search" type="search" :label="__('parts.search_sale')" wire:model.live.debounce.300ms="search" />
        <x-field name="show" :label="__('parts.show')" :options="$choices" wire:model.live="show" />
    </x-filter-bar>
    <x-card>
        <dl class="mb-2 flex flex-wrap gap-6">
            <div><dt class="text-sm text-mute">{{ __('parts.bills') }}</dt><dd class="text-2xl font-bold tabular-nums">{{ $sales->total() }}</dd></div>
            @if ($totals !== null)
                <x-amount :label="__('parts.total_sales')" :value="$totals['sales']" class="text-2xl" />
                <x-amount :label="__('people.total_baki')" :value="$totals['baki']" class="text-2xl" />
            @endif
        </dl>
        <x-part-sale-list :$sales :$sums />
        {{ $sales->links('components.pagination') }}
    </x-card>
</div>
