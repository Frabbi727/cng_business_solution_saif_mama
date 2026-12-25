<x-panel :rows="$suppliers">
    <x-slot:toolbar>
        <x-search-field :label="__('people.search_supplier')" />
        <x-button :href="route('people.suppliers.new')" class="max-sm:w-full sm:ml-auto"><x-icon name="plus" />{{ __('people.add_supplier') }}</x-button>
    </x-slot:toolbar>
    @if ($suppliers->isEmpty())
        <x-empty icon="people">{{ $search === '' ? __('common.no_entries') : __('filters.no_rows') }}</x-empty>
    @else
        <x-list-table>
            <x-slot:head>
                <th scope="col">{{ __('settings.name') }}</th>
                <th scope="col" class="max-sm:hidden">{{ __('people.phone') }}</th>
                <th scope="col" class="max-lg:hidden">{{ __('people.address') }}</th>
                <th scope="col" class="text-right">{{ __('people.balance') }}</th>
                <th scope="col" class="max-sm:hidden"><span class="sr-only">{{ __('common.actions') }}</span></th>
            </x-slot:head>
            @foreach ($suppliers as $supplier)
                <tr wire:key="supplier-{{ $supplier->id }}">
                    <td>
                        <a href="{{ route('people.suppliers.show', $supplier) }}" class="font-medium break-words text-brand-dark hover:underline">{{ $supplier->name }}</a>
                        @unless ($supplier->is_active)<x-badge class="ml-2">{{ __('settings.off') }}</x-badge>@endunless
                        <p class="text-sm text-mute tabular-nums sm:hidden">{{ $supplier->phone }}</p>
                    </td>
                    <td class="whitespace-nowrap tabular-nums max-sm:hidden">{{ $supplier->phone }}</td>
                    <td class="break-words text-mute max-lg:hidden">{{ $supplier->address }}</td>
                    <td class="text-right"><x-party-balance :balance="$balances[$supplier->id]" /></td>
                    <td class="w-px py-1! max-sm:hidden"><div class="flex justify-end">
                        @if (App\Support\Money::compare($balances[$supplier->id], '0') > 0)<x-icon-button icon="money" :href="route('money.pay', ['supplier' => $supplier->id])" :label="__('people.pay').': '.$supplier->name" />@endif
                        <x-icon-button icon="eye" :href="route('people.suppliers.show', $supplier)" :label="__('common.view').' '.$supplier->name" />
                        <x-icon-button icon="edit" :href="route('people.suppliers.edit', $supplier)" :label="__('settings.edit').' '.$supplier->name" />
                    </div></td>
                </tr>
            @endforeach
        </x-list-table>
    @endif
</x-panel>
