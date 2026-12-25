@php($count = count(array_filter((array) ($form['items'] ?? []), 'is_array')))
<div x-data="till({{ auth()->id() }})" x-effect="remember()" x-on:keydown.window="press($event)" x-on:sale-saved.window="saved()" x-on:draft-gone.window="forget()" class="flex flex-col gap-4 pb-20 lg:pb-0">
    <x-item-error />
    @if ($cartNotice !== '')<p role="status" class="rounded-md bg-sun px-3 py-2 text-sm font-medium text-sun-ink">{{ $cartNotice }}</p>@endif
    @php($changed = array_intersect_key($newPrices, array_flip(array_filter(array_column(array_filter((array) ($form['items'] ?? []), 'is_array'), 'part_id'), 'is_scalar'))))
    @if ($changed !== [])
        <div role="status" class="flex flex-wrap items-center justify-between gap-3 rounded-md bg-sun px-3 py-2 font-medium text-sun-ink">
            <ul>@foreach ($changed as $newPrice)<li>{{ __('parts.price_changed', $newPrice) }}</li>@endforeach</ul>
            <x-button variant="plain" wire:click="takeNewPrices">{{ __('parts.take_new_prices') }}</x-button>
        </div>
    @endif
    <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_26rem] xl:grid-cols-[minmax(0,1fr)_30rem]">
        <x-product-tiles :$tiles :$tabs :$openTab :$kinds :$openKind :$hasMore :search="$partSearch" :can-sell-none="($form['date'] ?? null) !== today()->toDateString()"><x-till-tools /></x-product-tiles>
        {{-- On a phone the cart and the payment open together over the products. --}}
        <form wire:submit="save" x-bind:class="{ 'max-lg:hidden': ! cart }" class="max-lg:fixed max-lg:inset-0 max-lg:z-40 max-lg:hidden max-lg:overflow-x-hidden max-lg:overflow-y-auto max-lg:bg-white lg:contents">
            <section class="flex flex-col border-line bg-white lg:sticky lg:top-18 lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:h-[calc(100dvh-5.5rem)] lg:rounded-lg lg:border" aria-label="{{ __('parts.cart') }}">
                <div class="flex flex-col gap-3 p-4">
                    <div class="flex items-center gap-2">
                        <h2 class="flex flex-1 items-center gap-2 text-lg font-semibold"><x-icon name="cart" class="text-mute" />{{ __('parts.cart') }} @if ($count)<span class="text-sm font-normal text-mute tabular-nums">({{ $count }})</span>@endif</h2>
                        <button type="button" x-on:click="run('F7')" class="inline-flex whitespace-nowrap min-h-8 items-center gap-1.5 rounded-md border border-line bg-page px-2.5 text-sm font-medium hover:border-mute pointer-coarse:min-h-control">{{ __('parts.held_carts') }}@if ($heldCarts->isNotEmpty())<span class="grid h-4.5 min-w-4.5 place-items-center rounded-full bg-ink px-1 text-xs text-white tabular-nums">{{ $heldCarts->count() }}</span>@endif</button>
                        <button type="button" x-on:click="run('F6')" @disabled($count === 0) class="inline-flex min-h-8 items-center gap-1.5 rounded-md border border-amber-300 bg-amber-50 px-2.5 text-sm font-medium text-amber-800 hover:border-amber-500 disabled:opacity-50 pointer-coarse:min-h-control"><x-icon name="pause" class="size-4" />{{ __('parts.hold') }}</button>
                        @if ($count)<x-icon-button icon="trash" :label="__('parts.empty_cart')" class="size-8 hover:text-act-pay pointer-coarse:size-control" wire:click="askToEmpty" />@endif
                        <x-icon-button icon="close" :label="__('parts.close_cart')" class="lg:hidden" x-on:click="cart = false" />
                    </div>
                </div>
                <p x-show="recovered" x-cloak role="status" class="flex items-center gap-2 border-y border-amber-200 bg-amber-50 px-4 py-1 text-sm text-amber-800"><span class="flex-1">{{ __('parts.cart_is_back') }}</span><button type="button" wire:click="askToEmpty" class="min-h-8 font-medium underline pointer-coarse:min-h-control">{{ __('parts.discard_cart') }}</button></p>
                <div class="min-h-0 flex-1 overflow-y-auto px-4 pb-4" x-bind:class="recovered && 'pt-3'">
                    <x-sale-cart :$form :$picked :$bill :$customer :$customers :$discountTypes :$belowCost :$customerDue :$customerDues is-new>
                        @can('owner')<input id="form.date" type="date" wire:model.live="form.date" max="{{ today()->toDateString() }}" aria-label="{{ __('money.date') }}" @error('form.date') aria-invalid="true" @enderror class="min-h-control rounded-md max-sm:w-full sm:w-36 border border-field bg-white px-2.5">@endcan
                    </x-sale-cart>
                </div>
            </section>
            <section class="border-line bg-white p-4 lg:col-start-1 lg:rounded-lg lg:border max-lg:border-t" aria-label="{{ __('parts.received_now') }}">
                <x-sale-payment :$form :$bill :$chargeTypes :$customer :$accounts :$discountTypes :$due :$change :$over :$quickCash :$notes :$customerDue is-new>
                    <div class="sticky bottom-0 -mx-4 -mb-4 rounded-b-lg bg-white px-4 pt-1 pb-4">
                        <x-button type="submit" class="min-h-12 w-full rounded-lg text-lg" :disabled="$count === 0"><x-icon name="check" />{{ __('parts.review_sale') }}</x-button>
                    </div>
                </x-sale-payment>
            </section>
        </form>
    </div>
    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white p-2.5 lg:hidden">
        <button type="button" x-on:click="cart = true" class="flex min-h-12 w-full items-center gap-3 rounded-md bg-brand px-4 font-semibold text-white">
            <x-icon name="cart" /><span class="flex-1 text-left">{{ __('parts.cart') }} ({{ $count }})</span><span class="text-lg whitespace-nowrap tabular-nums">{{ App\Support\Money::format($bill['total']) }}</span>
        </button>
    </div>
    <x-held-carts :$heldCarts />
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
