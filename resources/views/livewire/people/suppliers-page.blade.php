<div class="flex flex-col gap-4">
    <x-card>
        <x-field name="search" type="search" :label="__('people.search_supplier')" wire:model.live.debounce.300ms="search" />
        @if ($suppliers->isEmpty())
            <x-empty class="mt-4">{{ __('filters.no_rows') }}</x-empty>
        @else
            <ul class="mt-2 divide-y divide-line">
                @foreach ($suppliers as $supplier)
                    <li wire:key="supplier-{{ $supplier->id }}" class="flex items-center justify-between gap-4 py-3">
                        <div class="min-w-0">
                            <a href="{{ route('people.suppliers.show', $supplier) }}" @class(['font-medium break-words text-brand-dark underline', 'line-through' => ! $supplier->is_active])>{{ $supplier->name }}</a>
                            <p class="text-sm break-words text-mute">{{ collect([$supplier->phone, $supplier->address])->filter()->join(', ') }}</p>
                        </div>
                        <x-party-balance :balance="$balances[$supplier->id]" />
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $suppliers->links('components.pagination') }}
    </x-card>
    <x-card :title="__('people.add_supplier')" class="max-w-3xl">
        <form wire:submit="save" class="flex flex-col gap-4">
            <x-supplier-fields />
            <div><x-button type="submit">{{ __('common.save') }}</x-button></div>
        </form>
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
