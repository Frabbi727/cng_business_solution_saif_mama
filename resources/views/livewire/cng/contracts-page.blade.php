<div class="flex flex-col gap-4">
    <x-filter-bar :$preset :error="$dateError">
        <x-field name="search" type="search" :label="__('cng.search_contract')" wire:model.live.debounce.300ms="search" />
        <x-field name="status" :label="__('cng.status')" :options="$statuses" wire:model.live="status" />
    </x-filter-bar>
    <x-figures>
        <x-figure :label="__('menu.cng_contracts')" :value="$contracts->total()" />
        @if ($total !== null)<x-figure :label="__('people.total_baki')" :value="App\Support\Money::format($total)" tone="bad" />@endif
    </x-figures>
    <x-panel :rows="$contracts"><x-contract-list :$contracts :$sums /></x-panel>
</div>
