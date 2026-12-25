<div class="flex flex-col gap-4">
    <x-filter-bar :$preset :error="$dateError" />
    <x-panel :title="__('parts.returns')" :rows="$returns">
        <x-slot:actions><x-button :href="route('parts.returns.new')"><x-icon name="plus" />{{ __('parts.new_return') }}</x-button></x-slot:actions>
        @if ($returns->isEmpty())
            <x-empty icon="undo">{{ __('filters.no_rows') }}</x-empty>
        @else
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('parts.bill') }}</th>
                    <th scope="col" class="max-sm:hidden">{{ __('money.date') }}</th>
                    <th scope="col" class="max-md:hidden">{{ __('parts.returned') }}</th>
                    <th scope="col" class="text-right max-sm:hidden">{{ __('parts.given_back') }}</th>
                    <th scope="col" class="text-right">{{ __('parts.total') }}</th>
                    <th scope="col" class="max-sm:hidden"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </x-slot:head>
                @foreach ($returns as $return)
                    @php($items = $return->items->map(fn ($item) => $item->describe())->join('; '))
                    <tr wire:key="return-{{ $return->id }}">
                        <td>
                            <a href="{{ $return->correctionUrl() }}" class="font-medium break-words text-brand-dark hover:underline">{{ $return->partSale ? $return->partSale->sale_no : __('parts.sold_before_app') }}</a>
                            @if ($return->partSale)<p class="text-sm break-words text-mute">{{ $return->partSale->buyerName() }}</p>@endif
                            <p class="text-sm break-words text-mute md:hidden">{{ $items }}</p>
                        </td>
                        <td class="whitespace-nowrap text-mute tabular-nums max-sm:hidden">{{ $return->date->format('d/m/Y') }}</td>
                        <td class="break-words max-md:hidden">{{ $items }}</td>
                        <td class="text-right whitespace-nowrap tabular-nums max-sm:hidden">{{ App\Support\Money::format($return->refund) }}</td>
                        <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($return->value) }}</td>
                        <td class="w-px py-1! max-sm:hidden"><div class="flex justify-end">
                            <x-icon-button icon="print" :href="route('print.part-returns', $return)" :label="__('parts.print_return')" />
                            <x-icon-button icon="edit" :href="$return->correctionUrl()" :label="__('settings.edit')" />
                        </div></td>
                    </tr>
                @endforeach
            </x-list-table>
        @endif
    </x-panel>
</div>
