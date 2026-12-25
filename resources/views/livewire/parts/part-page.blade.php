@use('App\Support\Money')
@use('App\Support\Quantity')
<div class="flex flex-col gap-4">
    <x-item-error />
    <x-record name="part" :title="$part->fullName()" :off="! $part->is_active" :state="$part->isLow() ? __('parts.low') : null" tone="bad">
        <x-slot:about>
            <x-about-line icon="tag">{{ $part->category->fullName() }}</x-about-line>
            @if ($part->code)<x-about-line icon="keyboard">{{ __('parts.code') }}: {{ $part->code }}</x-about-line>@endif
        </x-slot:about>
        <x-slot:actions>
            @can('owner')<x-button variant="plain" :href="route('parts.count.new', ['part' => $part->id])"><x-icon name="check" />{{ __('menu.parts_count') }}</x-button>@endcan
            <x-person-buttons :person="$part" :edit="route('parts.stock.edit', $part)" />
        </x-slot:actions>
        <x-slot:figures>
            <x-figure :label="__('parts.in_stock')" :value="Quantity::format($part->qty_on_hand).' '.$part->unit->name" :tone="$part->isLow() ? 'bad' : ''" />
            <x-figure :label="__('parts.sale_price')" :value="Money::format($part->sale_price)" />
            <x-figure :label="__('parts.min_stock')" :value="Quantity::format($part->min_stock)" />
            @can('owner')
                <x-figure :label="__('parts.stock_value')" :value="Money::format($part->stock_value)" />
                @if ($part->averageCost() !== null)<x-figure :label="__('parts.average_cost')" :value="Money::format($part->averageCost())" />@endif
            @endcan
        </x-slot:figures>
    </x-record>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
