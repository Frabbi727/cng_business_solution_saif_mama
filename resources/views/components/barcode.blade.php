{{-- A code as a barcode that any scanner reads. Give the height, and the width of its thinnest bar, for the place it is in. --}}
@props(['code', 'height' => '1.25rem', 'bar' => '1px'])
@php($bars = App\Support\Barcode::bars($code))
@if ($bars !== null)
    @php($at = 10)
    <svg role="img" aria-label="{{ $code }}" viewBox="0 0 {{ array_sum($bars) + 20 }} 40" preserveAspectRatio="none" shape-rendering="crispEdges" fill="#000"
        style="height: {{ $height }}; width: calc({{ $bar }} * {{ array_sum($bars) + 20 }}); max-width: 100%" {{ $attributes }}>
        @foreach ($bars as $index => $width)
            @if ($index % 2 === 0)<rect x="{{ $at }}" y="0" width="{{ $width }}" height="40" />@endif
            @php($at += $width)
        @endforeach
    </svg>
@endif
