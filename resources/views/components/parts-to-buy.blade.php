{{-- What can be bought, the products running low first. Pair with App\Livewire\Parts\BuyPage. --}}
@props(['parts', 'counts', 'shown', 'last', 'categories'])
@use('App\Support\Money')
@use('App\Support\Quantity')
<x-panel :rows="$parts" class="max-w-5xl">
    <x-slot:toolbar>
        <x-search-field name="partSearch" :label="__('parts.search')" />
        <div class="min-w-32 max-sm:w-full sm:w-52"><x-field name="categoryId" :label="__('parts.category')" :options="$categories" wire:model.live="categoryId" /></div>
        <div role="group" aria-label="{{ __('parts.show') }}" class="flex w-full flex-wrap gap-2">
            @foreach (['low' => __('parts.to_buy'), 'all' => __('filters.all'), 'none' => __('parts.no_stock')] as $key => $label)
                <button type="button" wire:key="show-{{ $key }}" wire:click="$set('show', '{{ $key }}')" aria-pressed="{{ $shown === $key ? 'true' : 'false' }}"
                    class="inline-flex min-h-control items-center gap-2 rounded-full border border-line bg-white px-4 font-medium hover:border-mute aria-pressed:border-act-buy aria-pressed:bg-act-buy aria-pressed:text-white">
                    {{ $label }}<span @class(['rounded-full px-2 text-sm tabular-nums', 'bg-white text-ink' => $shown === $key, 'bg-act-pay/10 text-act-pay' => $shown !== $key && $key !== 'all' && $counts[$key] > 0, 'bg-page text-mute' => $shown !== $key && ($key === 'all' || $counts[$key] === 0)])>{{ $counts[$key] }}</span>
                </button>
            @endforeach
        </div>
    </x-slot:toolbar>
    @error('form.items') <p role="alert" class="px-4 pt-3 text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
    @if ($parts->isEmpty())
        <x-empty icon="parts">{{ $shown === 'low' ? __('parts.all_enough') : __('settings.nothing_found') }}</x-empty>
    @else
        <ul class="divide-y divide-line">
            @foreach ($parts as $part)
                @php([$item, $isOut, $cost] = [$last[$part->id] ?? null, Quantity::isZero($part->qty_on_hand), $part->averageCost()])
                <li wire:key="part-{{ $part->id }}" class="grid grid-cols-[1fr_auto] items-center gap-x-4 gap-y-2 px-4 py-3 hover:bg-page md:grid-cols-[minmax(0,1fr)_9rem_7rem_7rem_auto]">
                    <div class="min-w-0 max-md:col-span-2">
                        <p class="flex flex-wrap items-center gap-x-2 gap-y-1"><span class="font-semibold break-words">{{ $part->fullName() }}</span>
                            @if ($isOut)<x-badge tone="bad">{{ __('parts.out_of_stock') }}</x-badge>@elseif ($part->isLow())<x-badge tone="warn">{{ __('parts.low') }}</x-badge>@endif</p>
                        <p class="text-sm text-mute tabular-nums">{{ $item ? __('parts.last_buy', ['date' => $item->purchase->date->format('d/m/Y'), 'amount' => Money::format(App\Services\PurchasePreview::each($item->line_total, $item->qty))]) : __('parts.never_bought') }}</p>
                    </div>
                    <dl class="contents tabular-nums">
                        <div class="max-md:col-span-2 max-md:flex max-md:items-baseline max-md:gap-2"><dt class="text-sm text-mute">{{ __('parts.in_stock') }}</dt>
                            <dd><span @class(['text-lg font-bold', 'text-act-pay' => $part->isLow(), 'text-act-receive' => ! $part->isLow()])>{{ Quantity::format($part->qty_on_hand) }}</span> {{ $part->unit->name }}
                                <span class="block text-sm text-mute max-md:inline">{{ __('parts.low_level', ['qty' => Quantity::format($part->min_stock)]) }}</span></dd></div>
                        <div class="max-md:hidden"><dt class="text-sm text-mute">{{ __('parts.average_cost') }}</dt><dd class="font-semibold">{{ $cost === null ? '—' : Money::format($cost) }}</dd></div>
                        <div class="max-md:hidden"><dt class="text-sm text-mute">{{ __('parts.sale_price') }}</dt><dd class="font-semibold">{{ Money::format($part->sale_price) }}</dd></div>
                    </dl>
                    <p class="text-sm tabular-nums md:hidden"><span class="text-mute">{{ __('parts.average_cost') }}</span> <strong>{{ $cost === null ? '—' : Money::format($cost) }}</strong><br><span class="text-mute">{{ __('parts.sale_price') }}</span> <strong>{{ Money::format($part->sale_price) }}</strong></p>
                    <x-button wire:click="addPart({{ $part->id }})" :aria-label="__('parts.buy').' '.$part->fullName()"><x-icon name="cart" class="size-4.5" />{{ __('parts.buy') }}</x-button>
                </li>
            @endforeach
        </ul>
    @endif
</x-panel>
