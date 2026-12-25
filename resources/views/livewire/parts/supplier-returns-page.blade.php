<div class="flex flex-col gap-4">
    <x-filter-bar :$preset :error="$dateError" />
    <x-panel :title="__('parts.returns')" :rows="$returns">
        <x-slot:actions><x-button :href="route('parts.supplier-returns.new')"><x-icon name="plus" />{{ __('parts.new_supplier_return') }}</x-button></x-slot:actions>
        @if ($returns->isEmpty())
            <x-empty icon="undo">{{ __('filters.no_rows') }}</x-empty>
        @else
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('people.supplier') }}</th>
                    <th scope="col" class="max-sm:hidden">{{ __('money.date') }}</th>
                    <th scope="col" class="text-right max-sm:hidden">{{ __('parts.supplier_refund') }}</th>
                    <th scope="col" class="text-right">{{ __('parts.total') }}</th>
                    <th scope="col" class="max-sm:hidden"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </x-slot:head>
                @foreach ($returns as $return)
                    <tr wire:key="return-{{ $return->id }}">
                        <td>
                            <a href="{{ $return->correctionUrl() }}" class="font-medium break-words text-brand-dark hover:underline">{{ $return->supplier->name }}</a>
                            <p class="text-sm break-words text-mute">{{ $return->items->map(fn ($item) => $item->describe())->join('; ') }}</p>
                            <p class="text-sm text-mute tabular-nums sm:hidden">{{ $return->date->format('d/m/Y') }}</p>
                        </td>
                        <td class="whitespace-nowrap tabular-nums max-sm:hidden">{{ $return->date->format('d/m/Y') }}</td>
                        <td class="text-right whitespace-nowrap tabular-nums max-sm:hidden">{{ App\Support\Money::format($return->refund) }}</td>
                        <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($return->value) }}</td>
                        <td class="w-px py-1! max-sm:hidden"><div class="flex justify-end"><x-icon-button icon="edit" :href="$return->correctionUrl()" :label="__('settings.edit').' '.$return->supplier->name" /></div></td>
                    </tr>
                @endforeach
            </x-list-table>
        @endif
    </x-panel>
</div>
