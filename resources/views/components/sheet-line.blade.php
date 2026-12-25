{{-- One amount of a sheet, in the same column as all the others. The slot holds a small explanation. --}}
@props(['label', 'value', 'sign' => '', 'tone' => '', 'strong' => false, 'part' => null])
<div {{ $attributes->class(['flex items-baseline justify-between gap-4 py-1', 'border-t border-ink/30 mt-1 pt-2 font-semibold' => $strong]) }}>
    <dt class="min-w-0 break-words">@if ($part)<x-money-part :$part />@endif{{ $label }}@if ($slot->isNotEmpty())<span class="block text-sm font-normal text-mute">{{ $slot }}</span>@endif</dt>
    <dd @class(['shrink-0 whitespace-nowrap tabular-nums', 'text-lg' => $strong, 'text-act-pay' => $tone === 'bad', 'text-brand-dark' => $tone === 'good'])>{{ $sign === '' ? '' : $sign.' ' }}{{ App\Support\Money::format($value) }}</dd>
</div>
