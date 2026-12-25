{{-- The windows to hold a cart and to take one back. Pair with the App\Livewire\Concerns\HoldsCarts trait, inside the "till" of app.js. --}}
@props(['heldCarts'])
<dialog x-ref="hold" wire:ignore.self x-on:cart-held.window="$el.close()" aria-labelledby="hold-title" class="m-auto w-[min(26rem,calc(100vw-2rem))] rounded-xl p-5 backdrop:bg-black/50">
    <form wire:submit="hold" class="flex flex-col gap-4">
        <h2 id="hold-title" class="text-lg font-semibold">{{ __('parts.hold_cart') }}</h2>
        <x-field name="holdName" :label="__('parts.hold_name')" :hint="__('parts.hold_hint')" maxlength="60" autocomplete="off" />
        <div class="flex justify-end gap-3"><x-button variant="plain" x-on:click="$refs.hold.close()">{{ __('common.cancel') }}</x-button><x-button type="submit"><x-icon name="pause" />{{ __('parts.hold_cart') }}</x-button></div>
    </form>
</dialog>
<dialog x-ref="held" wire:ignore.self aria-labelledby="held-title" class="m-auto max-h-[calc(100dvh-2rem)] w-[min(34rem,calc(100vw-2rem))] overflow-y-auto rounded-xl p-5 backdrop:bg-black/50">
    <div class="flex items-center justify-between gap-3">
        <h2 id="held-title" class="text-lg font-semibold">{{ __('parts.held_carts') }}</h2>
        <button type="button" x-on:click="$refs.held.close()" aria-label="{{ __('parts.close') }}" class="grid size-control place-items-center rounded-lg border border-line"><x-icon name="close" /></button>
    </div>
    @if ($heldCarts->isEmpty())
        <x-empty>{{ __('parts.no_held_carts') }}</x-empty>
    @else
        <ul class="mt-3 divide-y divide-line border-y border-line">
            @foreach ($heldCarts as $cart)
                <li wire:key="held-{{ $cart->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                    <div class="min-w-0 flex-1 basis-48">
                        <p class="font-semibold break-words">{{ $cart->logSummary()['name'] }}</p>
                        <p class="text-sm text-mute tabular-nums">{{ __('parts.held_by', ['count' => count($cart->form['items']), 'name' => $cart->creator->name, 'time' => $cart->updated_at->format('d/m/Y H:i')]) }}</p>
                    </div>
                    <p class="text-lg font-bold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($cart->total) }}</p>
                    <div class="flex gap-2">
                        <x-button x-on:click="$refs.held.close()" wire:click="resume({{ $cart->id }})">{{ __('parts.resume_cart') }}</x-button>
                        <button type="button" x-on:click="$refs.held.close()" wire:click="askToDiscard({{ $cart->id }})" aria-label="{{ __('parts.discard_cart') }}: {{ $cart->logSummary()['name'] }}" class="grid size-control place-items-center rounded-lg text-act-pay hover:bg-act-pay/10"><x-icon name="trash" /></button>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</dialog>
