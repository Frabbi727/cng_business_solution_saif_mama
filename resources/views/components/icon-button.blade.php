{{-- A button or link that is only an icon. The label is read aloud and shown on hover. --}}
@props(['icon', 'label', 'href' => null])
@php($look = 'relative grid size-control shrink-0 place-items-center rounded-md text-mute hover:bg-brand-pale hover:text-brand-dark disabled:opacity-50')
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['aria-label' => $label, 'title' => $label])->class($look) }}><x-icon :name="$icon" class="size-4.5" />{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'button', 'aria-label' => $label, 'title' => $label])->class($look) }}><x-icon :name="$icon" class="size-4.5" />{{ $slot }}</button>
@endif
