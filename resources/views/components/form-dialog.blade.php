{{-- A form over a list. Pair with the App\Livewire\Concerns\UsesFormDialog trait, or name the page's own actions. --}}
@props(['title', 'submit' => 'save', 'close' => 'closeForm', 'button' => null])
<dialog wire:key="form-dialog-{{ md5($title) }}" wire:ignore.self x-data x-init="$el.showModal(); $el.querySelector('input, select')?.focus()"
    x-on:cancel.prevent="$wire.{{ $close }}()" x-on:close="$wire.{{ $close }}()" aria-labelledby="form-dialog-title"
    class="m-auto max-h-[calc(100dvh-2rem)] w-[min(42rem,calc(100vw-2rem))] rounded-xl backdrop:bg-black/50">
    <form wire:submit="{{ $submit }}" class="flex max-h-[calc(100dvh-2rem)] flex-col">
        <div class="flex items-center justify-between gap-3 border-b border-line py-2 pr-3 pl-5">
            <h2 id="form-dialog-title" class="min-w-0 text-lg font-semibold break-words">{{ $title }}</h2>
            <x-icon-button icon="close" :label="__('common.cancel')" wire:click="{{ $close }}" />
        </div>
        <div class="min-h-0 flex-1 overflow-y-auto px-5 py-4"><x-item-error class="mb-4" />{{ $slot }}</div>
        <div class="flex justify-end gap-3 border-t border-line px-5 py-3">
            <x-button variant="plain" wire:click="{{ $close }}">{{ __('common.cancel') }}</x-button>
            <x-button type="submit">{{ $button ?? __('common.save') }}</x-button>
        </div>
    </form>
</dialog>
