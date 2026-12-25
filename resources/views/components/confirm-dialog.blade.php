{{-- Pair with the App\Livewire\Concerns\ConfirmsActions trait. One that is already open came back with the Back button, after its answer, so it goes away. --}}
@props(['message', 'token'])
@if ($message)
    <dialog wire:key="confirm-{{ $token }}" wire:ignore.self x-data x-init="$el.open ? $el.remove() : $el.showModal()"
        x-on:cancel.prevent="$wire.cancelConfirmation()" aria-labelledby="confirm-title" aria-describedby="confirm-message"
        class="m-auto w-[min(28rem,calc(100vw-2rem))] rounded-xl p-6 backdrop:bg-black/50">
        <h2 id="confirm-title" class="text-lg font-semibold">{{ __('common.confirm_title') }}</h2>
        <p id="confirm-message" class="mt-2">{{ $message }}</p>
        <div class="mt-6 flex justify-end gap-3">
            <x-button variant="plain" wire:click="cancelConfirmation" autofocus>{{ __('common.cancel') }}</x-button>
            <x-button wire:click="confirmed('{{ $token }}')">{{ __('common.confirm') }}</x-button>
        </div>
    </dialog>
@endif
