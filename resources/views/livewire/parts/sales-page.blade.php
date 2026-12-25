<div class="flex flex-col gap-4">
    <x-filter-bar :$preset :error="$dateError">
        <x-field name="search" type="search" :label="__('parts.search_sale')" wire:model.live.debounce.300ms="search" />
        <x-field name="show" :label="__('parts.show')" :options="$choices" wire:model.live="show" />
    </x-filter-bar>
    <x-figures>
        <x-figure :label="__('parts.bills')" :value="$sales->total()" />
        @if ($totals !== null)
            <x-figure :label="__('parts.total_sales')" :value="App\Support\Money::format($totals['sales'])" />
            <x-figure :label="__('people.total_baki')" :value="App\Support\Money::format($totals['baki'])" tone="bad" />
        @endif
    </x-figures>
    <x-panel :rows="$sales"><x-part-sale-list :$sales :$sums /></x-panel>
</div>
