@use('App\Support\Money')
@php($inStock = $unit->status === App\Enums\UnitStatus::InStock)
<x-record name="unit" :title="$unit->name()" :state="$unit->status->label()" :tone="$unit->status->tone()">
    <x-slot:about>
        <span>{{ __('cng.chassis_no') }}: <span class="text-ink">{{ $unit->chassis_no }}</span></span>
        <span>{{ __('cng.engine_no') }}: <span class="text-ink">{{ $unit->engine_no }}</span></span>
    </x-slot:about>
    <x-slot:actions>
        @if ($inStock)
            <x-button :href="route('cng.sell', ['unit' => $unit->id])"><x-icon name="cart" />{{ __('menu.cng_sell') }}</x-button>
            @if ($isOwner)<x-button variant="plain" :href="route('cng.stock.cost', $unit)"><x-icon name="plus" />{{ __('cng.add_cost') }}</x-button>@endif
        @endif
    </x-slot:actions>
    @if ($unit->contracts->isNotEmpty())
        <x-panel :title="__('menu.cng_contracts')">
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('reports.column.contract') }}</th>
                    <th scope="col">{{ __('people.customer') }}</th>
                    <th scope="col">{{ __('cng.status') }}</th>
                </x-slot:head>
                @foreach ($unit->contracts as $contract)
                    <tr wire:key="sale-{{ $contract->id }}">
                        <td><a href="{{ route('cng.contracts.show', $contract) }}" class="font-medium text-brand-dark hover:underline">{{ $contract->contract_no }}</a></td>
                        <td class="break-words">{{ $contract->customer->name }}</td>
                        <td><x-badge :tone="$contract->status->tone()">{{ $contract->status->label() }}</x-badge></td>
                    </tr>
                @endforeach
            </x-list-table>
        </x-panel>
    @endif
    @if ($isOwner)
        <x-panel :title="__('cng.cost_of_this')">
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('cng.cost_name') }}</th>
                    <th scope="col" class="max-sm:hidden">{{ __('money.date') }}</th>
                    <th scope="col" class="text-right">{{ __('money.amount') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </x-slot:head>
                <tr>
                    <td><p class="font-medium">{{ __('cng.price') }}</p>@if ($unit->purchase)<p class="text-sm break-words text-mute">{{ $unit->purchase->supplier->name }}</p>@endif</td>
                    <td class="whitespace-nowrap text-mute tabular-nums max-sm:hidden">{{ $unit->purchase?->date->format('d/m/Y') }}</td>
                    <td class="text-right whitespace-nowrap tabular-nums">{{ Money::format($unit->purchase_price) }}</td>
                    <x-row-actions>@if ($unit->purchase)<x-icon-button icon="edit" :href="route('cng.purchases.edit', $unit->purchase)" :label="__('settings.edit').' '.$unit->purchase->entryTitle()" />@endif</x-row-actions>
                </tr>
                @unless (Money::isZero($unit->extra_share))
                    <tr><td class="font-medium">{{ __('cng.extra_cost') }}</td><td class="max-sm:hidden"></td><td class="text-right whitespace-nowrap tabular-nums">{{ Money::format($unit->extra_share) }}</td><td></td></tr>
                @endunless
                @foreach ($unit->costs as $cost)
                    <tr wire:key="cost-{{ $cost->id }}" @class(['text-mute line-through' => $cost->isCancelled()])>
                        <td class="font-medium break-words">{{ $cost->name }}</td>
                        <td class="whitespace-nowrap text-mute tabular-nums max-sm:hidden">{{ $cost->date->format('d/m/Y') }}</td>
                        <td class="text-right whitespace-nowrap tabular-nums">{{ Money::format($cost->amount) }}</td>
                        <x-row-actions><x-icon-button :icon="$cost->isCancelled() ? 'eye' : 'edit'" :href="route('cng.costs.edit', $cost)" :label="__('settings.edit').' '.$cost->name" /></x-row-actions>
                    </tr>
                @endforeach
                <x-slot:foot><th scope="row">{{ __('cng.total_cost') }}</th><td class="max-sm:hidden"></td><td class="text-right whitespace-nowrap tabular-nums">{{ Money::format($unit->total_cost) }}</td><td></td></x-slot:foot>
            </x-list-table>
        </x-panel>
    @endif
</x-record>
