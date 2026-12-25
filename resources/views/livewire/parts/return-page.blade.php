<div class="flex flex-col gap-4">
    <x-item-error class="max-w-4xl" />
    <x-card class="flex max-w-4xl flex-col gap-4">
        @if (! $isStarted)
            <x-field name="saleSearch" type="search" :label="__('parts.search_sale')" autocomplete="off" wire:model.live.debounce.300ms="saleSearch" />
            @if ($sales->isNotEmpty())
                <ul class="divide-y divide-line rounded-lg border border-line">
                    @foreach ($sales as $found)
                        <li wire:key="sale-{{ $found->id }}"><button type="button" wire:click="chooseSale({{ $found->id }})" class="flex min-h-12 w-full items-center justify-between gap-4 px-3 py-2 text-left hover:bg-brand-pale">
                            <span class="min-w-0 font-medium break-words">{{ $found->sale_no }}, {{ $found->buyerName() }}<span class="block text-sm font-normal text-mute">{{ $found->date->format('d/m/Y') }}</span></span>
                            <span class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($found->total) }}</span></button></li>
                    @endforeach
                </ul>
            @elseif (trim($saleSearch) !== '')
                <x-empty>{{ __('settings.nothing_found') }}</x-empty>
            @endif
            <div><x-button variant="plain" wire:click="withoutSale">{{ __('parts.sold_before_app') }}</x-button></div>
        @else
            <div class="flex items-center justify-between gap-4">
                <p class="min-w-0 font-semibold break-words">{{ $sale ? $sale->sale_no.', '.$sale->buyerName() : __('parts.sold_before_app') }}</p>
                <x-button variant="plain" wire:click="stop">{{ __('cng.change') }}</x-button>
            </div>
            <form wire:submit="save" class="flex flex-col gap-4">
                <x-part-return-fields :$form :$sale :$picked :$found :search="$partSearch" :$returned :$value :$refund :$accounts />
                <div><x-button type="submit">{{ __('common.save') }}</x-button></div>
            </form>
        @endif
    </x-card>
    <x-filter-bar :$preset :error="$dateError" />
    <x-card :title="__('parts.returns')">
        @if ($returns->isEmpty())
            <x-empty>{{ __('filters.no_rows') }}</x-empty>
        @else
            <ul class="divide-y divide-line">
                @foreach ($returns as $return)
                    <li wire:key="return-{{ $return->id }}" class="flex items-center justify-between gap-4 py-3">
                        <div class="min-w-0">
                            <a href="{{ $return->correctionUrl() }}" class="font-medium break-words text-brand-dark hover:underline">{{ $return->partSale ? $return->partSale->sale_no.', '.$return->partSale->buyerName() : __('parts.sold_before_app') }}</a>
                            <p class="text-sm break-words text-mute">{{ $return->date->format('d/m/Y') }}, {{ $return->items->map(fn ($item) => $item->describe())->join('; ') }}</p>
                        </div>
                        <p class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($return->value) }}</p>
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $returns->links('components.pagination') }}
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
