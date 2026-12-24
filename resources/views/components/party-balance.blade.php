{{-- Dena and advance are never shown as a negative amount. --}}
@props(['balance'])
@php($sign = App\Support\Money::compare($balance, '0'))
<span {{ $attributes->class(['whitespace-nowrap font-semibold tabular-nums', 'text-act-pay' => $sign > 0, 'text-act-buy' => $sign < 0]) }}>
    <span class="text-sm font-normal text-mute">{{ $sign < 0 ? __('people.advance') : __('people.dena') }}</span>
    {{ App\Support\Money::format(ltrim($balance, '-')) }}
</span>
