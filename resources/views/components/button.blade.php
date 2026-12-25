@props(['variant' => 'primary', 'href' => null])
@php
    $classes = 'inline-flex min-h-control items-center justify-center gap-2 rounded-md px-3.5 font-medium disabled:opacity-60 data-loading:opacity-60 '.[
        'primary' => 'bg-brand text-white hover:bg-brand-dark',
        'plain' => 'border border-line bg-white text-ink hover:bg-page',
        'remove' => 'border border-line bg-white text-act-pay hover:border-act-pay hover:bg-act-pay/5',
        'danger' => 'bg-act-pay text-white hover:brightness-90',
    ][$variant];
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'button'])->class($classes) }}>{{ $slot }}</button>
@endif
