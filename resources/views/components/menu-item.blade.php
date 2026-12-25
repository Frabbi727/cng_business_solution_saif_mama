{{-- One action in x-more-menu. --}}
@props(['icon', 'href' => null, 'danger' => false])
@php($look = 'flex min-h-control w-full items-center gap-3 rounded-md px-3 text-left hover:bg-page '.($danger ? 'text-act-pay' : ''))
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($look) }}><x-icon :name="$icon" class="size-4.5" />{{ $slot }}</a>
@else
    <button type="button" {{ $attributes->class($look) }}><x-icon :name="$icon" class="size-4.5" />{{ $slot }}</button>
@endif
