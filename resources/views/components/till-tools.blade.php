{{-- The shortcut keys as buttons, with the windows for the full list and for cash in and out. Inside the "till" of app.js. --}}
@php($chip = 'inline-flex min-h-7 items-center gap-1.5 rounded border border-line bg-white px-2 text-xs text-mute hover:border-mute hover:text-ink pointer-coarse:min-h-control')
<div class="flex flex-wrap items-center gap-1.5">
    @foreach (['F1' => 'parts.shortcuts', 'F2' => 'parts.find', 'F4' => 'parts.customer', 'F6' => 'parts.hold', 'F7' => 'parts.held_carts', 'F8' => 'parts.pay'] as $key => $label)
        <button type="button" x-on:click="run('{{ $key }}')" class="{{ $chip }} max-lg:hidden"><kbd class="font-sans font-semibold text-ink">{{ $key }}</kbd>{{ __($label) }}</button>
    @endforeach
    @can('owner')<button type="button" x-on:click="$refs.cash.showModal()" class="{{ $chip }}"><x-icon name="swap" class="size-3.5" />{{ __('parts.cash_in_out') }}</button>@endcan
</div>
@can('owner')
    <dialog x-ref="cash" wire:ignore.self aria-labelledby="cash-title" class="m-auto w-[min(26rem,calc(100vw-2rem))] rounded-xl p-5 backdrop:bg-black/50">
        <h2 id="cash-title" class="text-lg font-semibold">{{ __('parts.cash_in_out') }}</h2>
        <p class="mt-1 text-mute">{{ __('parts.cart_waits') }}</p>
        <div class="mt-4 flex flex-col gap-3">
            <x-button variant="plain" :href="route('money.owner')">{{ __('menu.money_owner') }}</x-button>
            <x-button variant="plain" :href="route('expenses.new')">{{ __('menu.expenses_new') }}</x-button>
            <x-button variant="plain" x-on:click="$refs.cash.close()">{{ __('parts.go_back') }}</x-button>
        </div>
    </dialog>
@endcan
<dialog x-ref="keys" wire:ignore.self aria-labelledby="keys-title" class="m-auto w-[min(26rem,calc(100vw-2rem))] rounded-xl p-5 backdrop:bg-black/50">
    <h2 id="keys-title" class="text-lg font-semibold">{{ __('parts.shortcuts') }}</h2>
    <dl class="mt-3 grid grid-cols-[auto_1fr] items-baseline gap-x-5 gap-y-2">
        @foreach (['F1' => 'parts.shortcuts', 'F2, /' => 'parts.search', 'F4' => 'parts.choose_customer', 'F6' => 'parts.hold_cart', 'F7' => 'parts.held_carts', 'F8' => 'parts.received_now', 'F9' => 'parts.pay_all', 'F10, Ctrl+Enter' => 'parts.review_sale', 'Esc' => 'parts.close'] as $key => $label)
            <dt class="font-semibold whitespace-nowrap">{{ $key }}</dt><dd>{{ __($label) }}</dd>
        @endforeach
    </dl>
    <p class="mt-3 text-sm text-mute">{{ __('parts.code_tip') }}</p>
    <div class="mt-5 flex justify-end"><x-button variant="plain" x-on:click="$refs.keys.close()" autofocus>{{ __('parts.close') }}</x-button></div>
</dialog>
