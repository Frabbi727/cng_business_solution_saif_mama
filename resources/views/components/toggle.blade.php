@props(['name', 'label', 'hint' => null])
<label class="flex min-h-control cursor-pointer items-center gap-3">
    <input type="checkbox" role="switch" wire:model="{{ $name }}" {{ $attributes->class('peer sr-only') }}>
    <span aria-hidden="true" class="relative h-7 w-12 shrink-0 rounded-full bg-mute transition-colors after:absolute after:top-1 after:left-1 after:size-5 after:rounded-full after:bg-white after:transition-transform peer-checked:bg-brand peer-checked:after:translate-x-5 peer-focus-visible:outline-3 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-focus"></span>
    <span><span class="font-medium">{{ $label }}</span>@if ($hint)<span class="block text-sm text-mute">{{ $hint }}</span>@endif</span>
</label>
