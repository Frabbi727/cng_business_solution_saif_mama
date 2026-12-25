<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="w-full sm:max-w-md"><x-field name="search" type="search" :label="__('people.search_supplier')" wire:model.live.debounce.300ms="search" /></div>
        <x-button wire:click="openForm" class="max-sm:w-full"><x-icon name="plus" />{{ __('people.add_supplier') }}</x-button>
    </div>
    <section class="overflow-hidden rounded-lg border border-line bg-white">
        @if ($suppliers->isEmpty())
            <x-empty class="p-4">{{ __('filters.no_rows') }}</x-empty>
        @else
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('settings.name') }}</th>
                    <th scope="col" class="max-sm:hidden">{{ __('people.phone') }}</th>
                    <th scope="col" class="max-md:hidden">{{ __('people.address') }}</th>
                    <th scope="col" class="text-right">{{ __('people.balance') }}</th>
                </x-slot:head>
                @foreach ($suppliers as $supplier)
                    <tr wire:key="supplier-{{ $supplier->id }}">
                        <td>
                            <a href="{{ route('people.suppliers.show', $supplier) }}" @class(['font-medium break-words text-brand-dark hover:underline', 'line-through' => ! $supplier->is_active])>{{ $supplier->name }}</a>
                            @if ($supplier->phone)<p class="text-sm text-mute sm:hidden">{{ $supplier->phone }}</p>@endif
                        </td>
                        <td class="whitespace-nowrap tabular-nums max-sm:hidden">{{ $supplier->phone }}</td>
                        <td class="break-words text-mute max-md:hidden">{{ $supplier->address }}</td>
                        <td class="text-right"><x-party-balance :balance="$balances[$supplier->id]" /></td>
                    </tr>
                @endforeach
            </x-list-table>
            <div class="border-t border-line px-4 pb-4">{{ $suppliers->links('components.pagination') }}</div>
        @endif
    </section>
    @if ($isFormOpen)
        <x-form-dialog :title="__('people.add_supplier')"><x-supplier-fields /></x-form-dialog>
    @endif
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
