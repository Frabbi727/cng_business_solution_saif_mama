<x-panel :rows="$customers">
    <x-slot:toolbar>
        <x-search-field :label="__('people.search_customer')" />
        <x-button :href="route('people.customers.new')" class="max-sm:w-full sm:ml-auto"><x-icon name="plus" />{{ __('people.add_customer') }}</x-button>
    </x-slot:toolbar>
    @if ($customers->isEmpty())
        <x-empty icon="people">{{ $search === '' ? __('common.no_entries') : __('filters.no_rows') }}</x-empty>
    @else
        <x-list-table>
            <x-slot:head>
                <th scope="col">{{ __('settings.name') }}</th>
                <th scope="col" class="max-sm:hidden">{{ __('people.phone') }}</th>
                <th scope="col" class="max-xl:hidden">{{ __('people.address') }}</th>
                <th scope="col" class="text-right max-lg:hidden">{{ __('people.total_bill') }}</th>
                <th scope="col" class="text-right max-lg:hidden">{{ __('people.paid') }}</th>
                <th scope="col" class="text-right">{{ __('people.baki') }}</th>
                <th scope="col" class="max-sm:hidden"><span class="sr-only">{{ __('common.actions') }}</span></th>
            </x-slot:head>
            @foreach ($customers as $customer)
                @php($owes = App\Support\Money::compare($balances[$customer->id], '0') > 0)
                <tr wire:key="customer-{{ $customer->id }}">
                    <td>
                        <a href="{{ route('people.customers.show', $customer) }}" class="font-medium break-words text-brand-dark hover:underline">{{ $customer->name }}</a>
                        @unless ($customer->is_active)<x-badge class="ml-2">{{ __('settings.off') }}</x-badge>@endunless
                        <p class="text-sm text-mute tabular-nums sm:hidden">{{ $customer->phone }}</p>
                    </td>
                    <td class="whitespace-nowrap tabular-nums max-sm:hidden">{{ $customer->phone }}</td>
                    <td class="break-words text-mute max-xl:hidden">{{ $customer->address }}</td>
                    <td class="text-right whitespace-nowrap tabular-nums max-lg:hidden">{{ App\Support\Money::format($totals[$customer->id]['bill']) }}</td>
                    <td class="text-right whitespace-nowrap tabular-nums max-lg:hidden">{{ App\Support\Money::format($totals[$customer->id]['paid']) }}</td>
                    <td @class(['text-right whitespace-nowrap tabular-nums', 'font-semibold text-act-pay' => $owes, 'text-mute' => ! $owes])>{{ App\Support\Money::format($balances[$customer->id]) }}</td>
                    <td class="w-px py-1! max-sm:hidden"><div class="flex justify-end">
                        @if ($owes)<x-icon-button icon="money" :href="route('money.receive', ['customer' => $customer->id])" :label="__('menu.money_receive').': '.$customer->name" />@endif
                        <x-icon-button icon="eye" :href="route('people.customers.show', $customer)" :label="__('common.view').' '.$customer->name" />
                        @can('owner')<x-icon-button icon="edit" :href="route('people.customers.edit', $customer)" :label="__('settings.edit').' '.$customer->name" />@endcan
                    </div></td>
                </tr>
            @endforeach
        </x-list-table>
    @endif
</x-panel>
