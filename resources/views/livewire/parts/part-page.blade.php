<div class="flex flex-col gap-4">
    <x-card class="flex flex-col gap-4">
        <div>
            <h2 @class(['text-2xl font-semibold break-words', 'line-through' => ! $part->is_active])>{{ $part->fullName() }}</h2>
            <p class="text-sm break-words text-mute">{{ $part->category->fullName() }}</p>
            @if ($part->code)<p class="text-sm break-words text-mute">{{ __('parts.code') }}: {{ $part->code }}</p>@endif
        </div>
        <dl class="flex flex-wrap gap-x-8 gap-y-3">
            <div>
                <dt class="text-sm text-mute">{{ __('parts.in_stock') }}</dt>
                <dd class="text-xl font-bold tabular-nums">{{ App\Support\Quantity::format($part->qty_on_hand) }} {{ $part->unit->name }}</dd>
                @if ($part->isLow())<dd class="text-sm font-semibold text-act-pay">{{ __('parts.low') }}</dd>@endif
            </div>
            <div><dt class="text-sm text-mute">{{ __('parts.sale_price') }}</dt><dd class="text-xl font-bold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($part->sale_price) }}</dd></div>
            <div><dt class="text-sm text-mute">{{ __('parts.min_stock') }}</dt><dd class="text-xl font-bold tabular-nums">{{ App\Support\Quantity::format($part->min_stock) }}</dd></div>
            @can('owner')
                <div><dt class="text-sm text-mute">{{ __('parts.stock_value') }}</dt><dd class="text-xl font-bold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($part->stock_value) }}</dd></div>
                @if ($part->averageCost() !== null)
                    <div><dt class="text-sm text-mute">{{ __('parts.average_cost') }}</dt><dd class="text-xl font-bold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($part->averageCost()) }}</dd></div>
                @endif
            @endcan
        </dl>
        @can('owner')<div><x-button variant="plain" :href="route('parts.count', ['part' => $part->id])">{{ __('menu.parts_count') }}</x-button></div>@endcan
        <x-person-buttons :person="$part" />
    </x-card>
    @if ($isEditing)
        <x-card :title="__('parts.change')" class="max-w-3xl">
            <form wire:submit="save" class="flex flex-col gap-4">
                <x-part-fields :$choices />
                <div class="flex gap-3">
                    <x-button type="submit">{{ __('common.save') }}</x-button>
                    <x-button variant="plain" wire:click="stop">{{ __('settings.stop_editing') }}</x-button>
                </div>
            </form>
        </x-card>
    @endif
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
