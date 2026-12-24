{{-- One amount on a bill. --}}
@props(['label', 'value', 'strong' => false])
<div @class(['flex justify-between gap-4 py-1.5', 'text-lg font-bold' => $strong])><dt>{{ $label }}</dt><dd class="whitespace-nowrap tabular-nums">{{ App\Support\Money::format($value) }}</dd></div>
