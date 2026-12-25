{{-- A code as a barcode that can be scanned from the screen or on paper, with the code under it. --}}
@props(['code'])
@php($bars = App\Support\Barcode::bars($code))
<figure {{ $attributes->class('inline-flex flex-col items-center gap-1 rounded-md border border-line bg-white px-3 py-2') }}>
    @if ($bars !== null)
        @php($at = 10)
        <svg role="img" aria-label="{{ $code }}" viewBox="0 0 {{ array_sum($bars) + 20 }} 40" preserveAspectRatio="none" shape-rendering="crispEdges" class="h-12 max-w-full" style="width: {{ (array_sum($bars) + 20) * 2 }}px" fill="#000">
            @foreach ($bars as $index => $width)
                @if ($index % 2 === 0)<rect x="{{ $at }}" y="0" width="{{ $width }}" height="40" />@endif
                @php($at += $width)
            @endforeach
        </svg>
    @endif
    <figcaption class="font-semibold tracking-wide tabular-nums">{{ $code }}</figcaption>
</figure>
