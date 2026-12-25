{{-- One figure of a record or a list. Red only when somebody still owes it. --}}
@props(['label', 'value', 'tone' => ''])
<div {{ $attributes->class('min-w-0') }}>
    <dt class="text-sm text-mute">{{ $label }}</dt>
    <dd @class(['text-xl font-semibold whitespace-nowrap tabular-nums', 'text-act-pay' => $tone === 'bad', 'text-brand-dark' => $tone === 'good'])>{{ $value }}</dd>
</div>
