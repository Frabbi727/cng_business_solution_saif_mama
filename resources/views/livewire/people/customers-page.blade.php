<div class="flex flex-col gap-4">
    <x-card>
        <x-field name="search" type="search" :label="__('people.search_customer')" wire:model.live.debounce.300ms="search" />
        @if ($customers->isEmpty())
            <x-empty class="mt-4">{{ __('filters.no_rows') }}</x-empty>
        @else
            <ul class="mt-2 divide-y divide-line">
                @foreach ($customers as $customer)
                    <li wire:key="customer-{{ $customer->id }}" class="flex items-center justify-between gap-4 py-3">
                        <div class="min-w-0">
                            <a href="{{ route('people.customers.show', $customer) }}" @class(['font-medium break-words text-brand-dark underline', 'line-through' => ! $customer->is_active])>{{ $customer->name }}</a>
                            <p class="text-sm break-words text-mute">{{ collect([$customer->phone, $customer->address])->filter()->join(', ') }}</p>
                        </div>
                        <p class="text-right whitespace-nowrap"><span class="text-sm text-mute">{{ __('people.baki') }}</span> <span class="font-semibold tabular-nums">{{ App\Support\Money::format($balances[$customer->id]) }}</span></p>
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $customers->links('components.pagination') }}
    </x-card>
    <x-card :title="__('people.add_customer')" class="max-w-3xl">
        <form wire:submit="save" class="flex flex-col gap-4">
            <x-customer-fields />
            <div><x-button type="submit">{{ __('common.save') }}</x-button></div>
        </form>
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
