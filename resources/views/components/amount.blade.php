{{-- One labelled amount. --}}
@props(['label', 'value'])
<div {{ $attributes }}><dt class="text-sm opacity-80">{{ $label }}</dt><dd class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($value) }}</dd></div>
