<div class="flex flex-col gap-4">
    <x-card class="flex flex-col gap-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <h2 @class(['text-2xl font-semibold break-words', 'line-through' => ! $supplier->is_active])>{{ $supplier->name }}</h2>
                @if ($supplier->phone)<p><a href="tel:{{ $supplier->phone }}" class="font-medium text-brand-dark underline">{{ $supplier->phone }}</a></p>@endif
                @if ($supplier->address)<p class="text-sm break-words text-mute">{{ $supplier->address }}</p>@endif
            </div>
            <x-party-balance :balance="$balance" class="text-2xl" />
        </div>
        <div><x-button :href="route('money.pay', ['supplier' => $supplier->id])">{{ __('people.pay') }}</x-button></div>
        <x-person-buttons :person="$supplier" />
    </x-card>
    @if ($isEditing)
        <x-card :title="__('people.change_supplier')" class="max-w-3xl">
            <form wire:submit="save" class="flex flex-col gap-4">
                <x-supplier-fields />
                <div class="flex gap-3">
                    <x-button type="submit">{{ __('common.save') }}</x-button>
                    <x-button variant="plain" wire:click="stop">{{ __('settings.stop_editing') }}</x-button>
                </div>
            </form>
        </x-card>
    @endif
    <x-card :title="__('people.history')">
        @if ($history->isEmpty())
            <x-empty>{{ __('filters.no_rows') }}</x-empty>
        @else
            <ul class="divide-y divide-line">
                @foreach ($history as $row)
                    <li wire:key="history-{{ $row->id }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3">
                        <div class="min-w-0">
                            <time datetime="{{ $row->date }}" class="text-sm text-mute">{{ Carbon\CarbonImmutable::parse($row->date)->format('d/m/Y') }}</time>
                            <a href="{{ $row->source->correctionUrl() }}" class="block font-medium break-words text-brand-dark underline">{{ $row->source->entryTitle() }}</a>
                        </div>
                        <div class="flex flex-wrap justify-end gap-x-6 gap-y-1 text-right">
                            @unless (App\Support\Money::isZero($row->added))<p class="whitespace-nowrap tabular-nums"><span class="text-sm text-mute">{{ __('people.dena_added') }}</span> {{ App\Support\Money::format($row->added) }}</p>@endunless
                            @unless (App\Support\Money::isZero($row->taken))<p class="whitespace-nowrap tabular-nums"><span class="text-sm text-mute">{{ __('people.dena_paid') }}</span> {{ App\Support\Money::format($row->taken) }}</p>@endunless
                            <x-party-balance :balance="$row->balance" />
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $history->links('components.pagination') }}
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
