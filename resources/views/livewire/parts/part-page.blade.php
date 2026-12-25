@use('App\Support\Money')
@use('App\Support\Quantity')
<div class="flex flex-col gap-4">
    <x-item-error />
    <x-record name="part" :title="$part->fullName()" :off="! $part->is_active" :state="$part->isLow() ? __('parts.low') : null" tone="bad" :tabs="array_filter([
        'prices' => [__('parts.price_changes'), $prices->total()],
        'purchases' => $purchases ? [__('parts.purchases'), $purchases->total()] : null,
        'sales' => [__('parts.sales'), $sales->total()],
    ])">
        <x-slot:about>
            <x-about-line icon="tag">{{ $part->category->fullName() }}</x-about-line>
        </x-slot:about>
        @if ($part->code)
            <x-slot:notice>
                <p class="mb-1 text-sm text-mute">{{ __('parts.code') }}</p>
                <x-barcode :code="$part->code" />
            </x-slot:notice>
        @endif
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
        <x-tab-panel name="prices" first><x-panel :rows="$prices"><x-price-history :$prices /></x-panel></x-tab-panel>
        @if ($purchases)<x-tab-panel name="purchases"><x-panel :rows="$purchases"><x-purchase-history :$purchases :unit="$part->unit->name" /></x-panel></x-tab-panel>@endif
        <x-tab-panel name="sales"><x-panel :rows="$sales"><x-sale-history :$sales :unit="$part->unit->name" /></x-panel></x-tab-panel>
    </x-record>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
