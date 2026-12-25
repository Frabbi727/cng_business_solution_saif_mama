{{-- The search box over a table. --}}
@props(['label', 'name' => 'search'])
<div {{ $attributes->class('relative w-full sm:max-w-sm sm:flex-1') }}>
    <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-mute" />
    <input type="search" id="{{ $name }}" wire:model.live.debounce.300ms="{{ $name }}" placeholder="{{ $label }}" aria-label="{{ $label }}" autocomplete="off" class="min-h-control w-full rounded-md border border-field bg-white pr-3 pl-9">
</div>
