<div class="flex flex-col gap-4">
    <x-filter-bar :$preset :error="$dateError" />
    <x-panel :title="__('parts.counts')" :rows="$adjustments">
        <x-slot:actions><x-button :href="route('parts.count.new')"><x-icon name="plus" />{{ __('parts.new_count') }}</x-button></x-slot:actions>
        @if ($adjustments->isEmpty())
            <x-empty icon="check">{{ __('filters.no_rows') }}</x-empty>
        @else
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('settings.name') }}</th>
                    <th scope="col" class="max-sm:hidden">{{ __('money.date') }}</th>
                    <th scope="col" class="max-sm:hidden">{{ __('parts.kind') }}</th>
                    <th scope="col" class="max-lg:hidden">{{ __('money.note') }}</th>
                    <th scope="col" class="text-right">{{ __('parts.quantity') }}</th>
                    <th scope="col" class="text-right max-sm:hidden">{{ __('parts.stock_value') }}</th>
                    <th scope="col" class="max-sm:hidden"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </x-slot:head>
                @foreach ($adjustments as $adjustment)
                    <tr wire:key="adjustment-{{ $adjustment->id }}">
                        <td>
                            <a href="{{ $adjustment->correctionUrl() }}" class="font-medium break-words text-brand-dark hover:underline">{{ $adjustment->part->fullName() }}</a>
                            <p class="text-sm text-mute sm:hidden">{{ $adjustment->date->format('d/m/Y') }}, {{ $adjustment->reason->label() }}</p>
                        </td>
                        <td class="whitespace-nowrap text-mute tabular-nums max-sm:hidden">{{ $adjustment->date->format('d/m/Y') }}</td>
                        <td class="max-sm:hidden">{{ $adjustment->reason->label() }}</td>
                        <td class="break-words text-mute max-lg:hidden">{{ $adjustment->note }}</td>
                        <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Quantity::format($adjustment->qty_change) }} {{ $adjustment->part->unit->name }}</td>
                        <td class="text-right whitespace-nowrap tabular-nums max-sm:hidden">{{ App\Support\Money::format($adjustment->value_change) }}</td>
                        <td class="w-px py-1! max-sm:hidden"><div class="flex justify-end"><x-icon-button icon="edit" :href="$adjustment->correctionUrl()" :label="__('settings.edit').' '.$adjustment->part->fullName()" /></div></td>
                    </tr>
                @endforeach
            </x-list-table>
        @endif
    </x-panel>
</div>
