{{-- A page that adds or changes one thing. The boxes go in the slot. Give another the wording of a second button that saves and stays. The title is a heading strip like the one of x-panel. The aside slot holds a button kept apart from saving, such as delete. --}}
@props(['title' => null, 'back' => null, 'submit' => 'save', 'button' => null, 'another' => null, 'aside' => null])
<form wire:submit="{{ $submit }}" {{ $attributes->class('w-full max-w-3xl rounded-lg border border-line bg-white') }}>
    @if ($title)<h2 class="flex min-h-14 items-center border-b border-line px-4 py-2.5 font-semibold">{{ $title }}</h2>@endif
    <div class="flex flex-col gap-5 p-4"><x-item-error />{{ $slot }}</div>
    <div class="flex flex-wrap justify-end gap-3 rounded-b-lg border-t border-line bg-page/60 px-4 py-3">
        @if ($aside)<div class="max-sm:order-last max-sm:w-full max-sm:*:w-full sm:mr-auto">{{ $aside }}</div>@endif
        @if ($back)<x-button variant="plain" :href="$back" class="max-sm:flex-1">{{ __('common.leave_form') }}</x-button>@endif
        @if ($another)<x-button variant="plain" wire:click="saveAndAddAnother" class="max-sm:order-last max-sm:w-full">{{ $another }}</x-button>@endif
        <x-button type="submit" class="max-sm:flex-1"><x-icon name="check" class="size-4.5" />{{ $button ?? __('common.save') }}</x-button>
    </div>
</form>
