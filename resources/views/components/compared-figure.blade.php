{{-- A figure beside the same days before. Whether more is good depends on the figure. --}}
@props(['label', 'now', 'before', 'beforeLabel', 'moreIsGood' => true, 'neutral' => false, 'large' => false])
@use('App\Support\Money')
@php
    // A percentage of nothing, or of a loss, says nothing.
    $percent = Money::compare($before, '0') > 0 ? bcround(bcdiv(bcmul(Money::sub($now, $before), '100', 2), $before, 4), 0) : null;
    $isMore = $percent !== null && ! str_starts_with($percent, '-');
    $isSame = $percent !== null && bccomp($percent, '0') === 0;
@endphp
<div {{ $attributes->class('min-w-0') }}>
    <dt class="text-sm text-mute">{{ $label }}</dt>
    <dd @class(['font-bold whitespace-nowrap tabular-nums', 'text-3xl' => $large, 'text-xl' => ! $large, 'text-act-pay' => str_starts_with($now, '-')])>{{ Money::format($now) }}</dd>
    <dd class="flex flex-wrap items-center gap-x-2 text-sm text-mute tabular-nums">
        @if ($percent !== null && ! $isSame)<span @class(['font-semibold', 'text-ink' => $neutral, 'text-brand-dark' => ! $neutral && $isMore === $moreIsGood, 'text-act-pay' => ! $neutral && $isMore !== $moreIsGood])>{{ $isMore ? '+' : '' }}{{ $percent }}%</span>@endif
        <span>{{ $beforeLabel }} {{ Money::format($before) }}</span>
    </dd>
    {{ $slot }}
</div>
