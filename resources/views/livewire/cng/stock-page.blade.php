<x-panel :rows="$units">
    <x-slot:toolbar>
        <x-search-field :label="__('cng.search')" />
        <div class="min-w-32 max-sm:flex-1 sm:w-40"><x-field name="brandId" :label="__('cng.brand')" :options="$brands" wire:model.live="brandId" /></div>
        <div class="min-w-32 max-sm:flex-1 sm:w-40"><x-field name="status" :label="__('cng.status')" :options="$statuses" wire:model.live="status" /></div>
        @can('owner')<x-button :href="route('cng.buy')" class="max-sm:w-full sm:ml-auto"><x-icon name="plus" />{{ __('menu.cng_buy') }}</x-button>@endcan
    </x-slot:toolbar>
    <dl class="flex flex-wrap gap-x-8 gap-y-1 border-b border-line px-4 py-2.5">
        <div class="flex items-baseline gap-2"><dt class="text-sm text-mute">{{ __('cng.count') }}</dt><dd class="font-semibold tabular-nums">{{ $units->total() }}</dd></div>
        @if ($total !== null)<div class="flex items-baseline gap-2"><dt class="text-sm text-mute">{{ __('cng.total_cost') }}</dt><dd class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($total) }}</dd></div>@endif
    </dl>
    @if ($units->isEmpty())
        <x-empty icon="cng">{{ __('filters.no_rows') }}</x-empty>
    @else
        <x-list-table>
            <x-slot:head>
                <th scope="col">{{ __('cng.model') }}</th>
                <th scope="col" class="max-sm:hidden">{{ __('cng.chassis_no') }}</th>
                <th scope="col" class="max-lg:hidden">{{ __('cng.engine_no') }}</th>
                <th scope="col">{{ __('cng.status') }}</th>
                @can('owner')<th scope="col" class="text-right max-sm:hidden">{{ __('cng.total_cost') }}</th>@endcan
                <th scope="col" class="max-sm:hidden"><span class="sr-only">{{ __('common.actions') }}</span></th>
            </x-slot:head>
            @foreach ($units as $unit)
                <tr wire:key="unit-{{ $unit->id }}">
                    <td>
                        <a href="{{ route('cng.stock.show', $unit) }}" class="font-medium break-words text-brand-dark hover:underline">{{ $unit->name() }}</a>
                        <p class="text-sm text-mute tabular-nums">{{ $unit->code() }}</p>
                        <p class="text-sm break-words text-mute sm:hidden">{{ $unit->chassis_no }}</p>
                    </td>
                    <td class="break-words max-sm:hidden">{{ $unit->chassis_no }}</td>
                    <td class="break-words text-mute max-lg:hidden">{{ $unit->engine_no }}</td>
                    <td><x-badge :tone="$unit->status->tone()">{{ $unit->status->label() }}</x-badge></td>
                    @can('owner')<td class="text-right font-semibold whitespace-nowrap tabular-nums max-sm:hidden">{{ App\Support\Money::format($unit->total_cost) }}</td>@endcan
                    <td class="w-px py-1! max-sm:hidden"><div class="flex justify-end">
                        @if ($unit->status === App\Enums\UnitStatus::InStock)<x-icon-button icon="cart" :href="route('cng.sell', ['unit' => $unit->id])" :label="__('menu.cng_sell').': '.$unit->name()" />@endif
                        <x-icon-button icon="eye" :href="route('cng.stock.show', $unit)" :label="__('common.view').' '.$unit->name()" />
                    </div></td>
                </tr>
            @endforeach
        </x-list-table>
    @endif
</x-panel>
