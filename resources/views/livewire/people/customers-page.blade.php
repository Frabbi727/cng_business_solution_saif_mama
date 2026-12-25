<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="w-full sm:max-w-md"><x-field name="search" type="search" :label="__('people.search_customer')" wire:model.live.debounce.300ms="search" /></div>
        <x-button wire:click="openForm" class="max-sm:w-full"><x-icon name="plus" />{{ __('people.add_customer') }}</x-button>
    </div>
    <section class="overflow-hidden rounded-lg border border-line bg-white">
        @if ($customers->isEmpty())
            <x-empty class="p-4">{{ __('filters.no_rows') }}</x-empty>
        @else
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('settings.name') }}</th>
                    <th scope="col" class="max-sm:hidden">{{ __('people.phone') }}</th>
                    <th scope="col" class="max-md:hidden">{{ __('people.address') }}</th>
                    <th scope="col" class="text-right">{{ __('people.baki') }}</th>
                </x-slot:head>
                @foreach ($customers as $customer)
                    <tr wire:key="customer-{{ $customer->id }}">
                        <td>
                            <a href="{{ route('people.customers.show', $customer) }}" @class(['font-medium break-words text-brand-dark hover:underline', 'line-through' => ! $customer->is_active])>{{ $customer->name }}</a>
                            @if ($customer->phone)<p class="text-sm text-mute sm:hidden">{{ $customer->phone }}</p>@endif
                        </td>
                        <td class="whitespace-nowrap tabular-nums max-sm:hidden">{{ $customer->phone }}</td>
                        <td class="break-words text-mute max-md:hidden">{{ $customer->address }}</td>
                        <td @class(['text-right whitespace-nowrap tabular-nums', 'font-semibold text-act-pay' => App\Support\Money::compare($balances[$customer->id], '0') > 0, 'text-mute' => App\Support\Money::compare($balances[$customer->id], '0') <= 0])>{{ App\Support\Money::format($balances[$customer->id]) }}</td>
                    </tr>
                @endforeach
            </x-list-table>
            <div class="border-t border-line px-4 pb-4">{{ $customers->links('components.pagination') }}</div>
        @endif
    </section>
    @if ($isFormOpen)
        <x-form-dialog :title="__('people.add_customer')"><x-customer-fields /></x-form-dialog>
    @endif
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
