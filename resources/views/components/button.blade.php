@props(['variant' => 'primary', 'href' => null])
@php
    $classes = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg px-4 font-semibold disabled:opacity-60 data-loading:opacity-60 '.[
        'primary' => 'bg-brand text-white hover:bg-brand-dark',
        'plain' => 'border border-line bg-white text-ink hover:bg-brand-pale',
        'danger' => 'bg-act-pay text-white hover:brightness-90',
    ][$variant];
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'button'])->class($classes) }}>{{ $slot }}</button>
@endif
