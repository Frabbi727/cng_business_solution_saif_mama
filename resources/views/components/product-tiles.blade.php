{{-- The products to tap on a sale. Pair with the App\Livewire\Concerns\ShowsProductTiles trait. --}}
@props(['tiles', 'tabs', 'openTab', 'kinds', 'openKind', 'hasMore', 'search', 'canSellNone' => false])
<section {{ $attributes->class('flex min-w-0 flex-col gap-3') }} aria-label="{{ __('parts.products') }}">
    @if ($kinds !== [])
        <div class="flex gap-0.5 self-start rounded-md bg-line/60 p-0.5" role="group" aria-label="{{ __('settings.kind') }}">
            @foreach ($kinds as $kind)
                <button type="button" wire:key="kind-{{ $kind->value }}" wire:click="$set('kind', '{{ $kind->value }}')" aria-pressed="{{ $kind === $openKind ? 'true' : 'false' }}"
                    class="min-h-control rounded px-4 text-sm font-medium text-mute aria-pressed:bg-white aria-pressed:text-ink">{{ $kind->shortLabel() }}</button>
            @endforeach
        </div>
    @endif
    <div class="flex flex-col gap-1">
        <div class="flex items-center gap-1">
            <div class="relative flex-1">
                <x-icon name="search" class="pointer-events-none absolute inset-y-0 left-3 my-auto size-4.5 text-mute" />
                <input id="partSearch" type="search" wire:model.live.debounce.300ms="partSearch" wire:keydown.enter.prevent="enterCode" autocomplete="off" enterkeyhint="done"
                    aria-label="{{ __('parts.search') }}" placeholder="{{ __('parts.scan_or_type') }}" @error('partSearch') aria-invalid="true" aria-describedby="partSearch-error" @enderror
                    class="min-h-12 w-full rounded-lg border border-line bg-white pr-3 pl-10 text-lg">
            </div>
        </div>
        @error('partSearch') <p id="partSearch-error" role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
    </div>
    {{ $slot }}
    @if (count($tabs) > 1 && trim($search) === '')
        <div class="-mx-1 flex gap-1.5 overflow-x-auto px-1 py-1 [scrollbar-width:none]" role="group" aria-label="{{ __('parts.category') }}">
            @foreach ($tabs as $value => $label)
                <button type="button" wire:key="tab-{{ $value }}" wire:click="$set('tab', '{{ $value }}')" aria-pressed="{{ (string) $value === $openTab ? 'true' : 'false' }}"
                    class="min-h-8 shrink-0 rounded-full border border-line bg-white px-3.5 text-sm hover:border-mute aria-pressed:border-ink aria-pressed:bg-ink aria-pressed:text-white pointer-coarse:min-h-control">{{ $label }}</button>
            @endforeach
        </div>
    @endif
    @if ($tiles->isEmpty())
        <x-empty>{{ trim($search) === '' ? __('parts.nothing_to_sell') : __('settings.nothing_found') }}</x-empty>
    @else
        <ul class="grid grid-cols-2 gap-2.5 lg:max-h-[max(17rem,calc(100dvh-40rem))] lg:overflow-y-auto sm:grid-cols-3 xl:grid-cols-4">
            @foreach ($tiles as $tile)
                @php($one = $tile['parts']->count() === 1 ? $tile['parts']->first() : null)
                <li wire:key="{{ $tile['key'] }}" x-data="{ open: false }" x-bind:class="open && 'col-span-2'" class="flex flex-col rounded-lg border border-line bg-white hover:border-brand">
                    <button type="button" @if ($one) wire:click="addPart({{ $one->id }})" @disabled(! $canSellNone && App\Support\Quantity::isZero($one->qty_on_hand)) @else x-on:click="open = ! open" x-bind:aria-expanded="open" @endif
                        class="flex flex-1 flex-col gap-0.5 rounded-lg p-3 text-left active:bg-brand-pale disabled:cursor-not-allowed disabled:bg-page">
                        <span class="font-medium break-words">{{ $tile['name'] }}</span>
                        <span class="text-sm break-words text-mute">{{ collect([$tile['brand'], $tile['grade'], $one?->size])->filter()->join(', ') }}</span>
                        @if ($one)
                            <span class="mt-auto flex flex-wrap items-baseline justify-between gap-x-2 pt-2">
                                <span class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($one->sale_price) }}</span>
                                <x-stock-left :part="$one" />
                            </span>
                        @else
                            <span class="mt-auto flex items-center justify-between gap-2 pt-2 text-sm font-medium text-brand-dark">
                                {{ __('parts.sizes', ['count' => $tile['parts']->count()]) }}
                                <x-icon name="chevron" class="transition-transform motion-reduce:transition-none" x-bind:class="open && 'rotate-90'" />
                            </span>
                        @endif
                    </button>
                    @unless ($one)
                        <ul x-show="open" x-cloak class="divide-y divide-line border-t border-line">
                            @foreach ($tile['parts'] as $part)
                                <li wire:key="size-{{ $part->id }}">
                                    <button type="button" wire:click="addPart({{ $part->id }})" @disabled(! $canSellNone && App\Support\Quantity::isZero($part->qty_on_hand))
                                        class="flex min-h-control w-full flex-wrap items-center justify-between gap-x-3 px-3 py-2 text-left hover:bg-brand-pale disabled:cursor-not-allowed disabled:bg-page">
                                        <span class="font-medium">{{ $part->size ?? __('parts.no_size') }}</span>
                                        <span class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($part->sale_price) }}</span>
                                        <x-stock-left :$part class="w-full" />
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @endunless
                </li>
            @endforeach
        </ul>
        @if ($hasMore)<x-button variant="plain" class="self-center" wire:click="showMore">{{ __('parts.show_more') }}</x-button>@endif
    @endif
</section>
