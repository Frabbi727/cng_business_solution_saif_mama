@use('App\Support\Money')
<div class="flex flex-col gap-4">
    @if ($overview !== null && $overview['active'] + $overview['completed'] > 0)
        <x-panel :title="__('cng.all_kisti_contracts')">
            <dl class="grid grid-cols-2 gap-x-6 gap-y-3 px-4 py-3 sm:grid-cols-4">
                <x-figure :label="__('cng.total_value')" :value="Money::format($overview['value'])" />
                <x-figure :label="__('people.total_received')" :value="Money::format($overview['received'])" tone="good" />
                <x-figure :label="__('people.baki')" :value="Money::format($overview['due'])" :tone="Money::isZero($overview['due']) ? '' : 'bad'" />
                <x-figure :label="__('cng.overdue')" :value="Money::format($overview['overdue'])" :tone="Money::isZero($overview['overdue']) ? '' : 'bad'" />
                <x-figure :label="__('cng.paid_ahead')" :value="Money::format($overview['ahead'])" />
                <x-figure :label="__('enums.adjustment_type.waiver')" :value="Money::format($overview['waived'])" />
                <x-figure :label="__('cng.active_contracts')" :value="$overview['active']" />
                <x-figure :label="__('cng.completed_contracts')" :value="$overview['completed']" />
            </dl>
        </x-panel>
    @endif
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
