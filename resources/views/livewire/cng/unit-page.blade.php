@use('App\Support\Money')
@php($inStock = $unit->status === App\Enums\UnitStatus::InStock)
<x-record name="unit" :title="$unit->name()" :state="$unit->status->label()" :tone="$unit->status->tone()">
    <x-slot:about>
        <span>{{ __('cng.chassis_no') }}: <span class="text-ink">{{ $unit->chassis_no }}</span></span>
        <span>{{ __('cng.engine_no') }}: <span class="text-ink">{{ $unit->engine_no }}</span></span>
    </x-slot:about>
    <x-slot:notice>
        <p class="mb-1 text-sm text-mute">{{ __('parts.code') }}</p>
        <x-barcode :code="$unit->code()" />
    </x-slot:notice>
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
    @if ($costs)
        @foreach (array_filter(['cng.cost_of_this' => $costs['groups'], 'cng.before_return' => $costs['before']]) as $title => $groups)
            <x-panel :title="__($title)">
                <x-list-table>
                    <x-slot:head>
                        <th scope="col">{{ __('cng.cost_name') }}</th>
                        <th scope="col" class="max-sm:hidden">{{ __('money.date') }}</th>
                        <th scope="col" class="text-right">{{ __('money.amount') }}</th>
                        <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
                    </x-slot:head>
                    <x-unit-cost-rows :$groups />
                    @if ($loop->first)
                        <x-slot:foot><th scope="row">{{ __('cng.actual_cost') }}</th><td class="max-sm:hidden"></td><td class="text-right text-lg whitespace-nowrap tabular-nums">{{ Money::format($unit->total_cost) }}</td><td></td></x-slot:foot>
                    @endif
                </x-list-table>
            </x-panel>
        @endforeach
    @endif
</x-record>
