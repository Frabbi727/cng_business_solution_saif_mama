<div class="flex flex-col gap-4">
    <x-button :href="route('parts.supplier-returns.new')" class="max-sm:w-full sm:self-end"><x-icon name="plus" />{{ __('parts.new_supplier_return') }}</x-button>
    <x-filter-bar :$preset :error="$dateError" />
    <section class="overflow-hidden rounded-lg border border-line bg-white">
        @if ($returns->isEmpty())
            <x-empty class="p-4">{{ __('filters.no_rows') }}</x-empty>
        @else
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('people.supplier') }}</th>
                    <th scope="col" class="max-sm:hidden">{{ __('money.date') }}</th>
                    <th scope="col" class="text-right max-sm:hidden">{{ __('parts.supplier_refund') }}</th>
                    <th scope="col" class="text-right">{{ __('parts.total') }}</th>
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
                    </tr>
                @endforeach
            </x-list-table>
            <div class="border-t border-line px-4 pb-4">{{ $returns->links('components.pagination') }}</div>
        @endif
    </section>
</div>
