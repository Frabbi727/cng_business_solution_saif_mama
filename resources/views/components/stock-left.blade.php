@props(['part'])
@php($isOut = App\Support\Quantity::isZero($part->qty_on_hand))
<span {{ $attributes->class(['text-sm whitespace-nowrap tabular-nums', 'font-medium text-act-pay' => $isOut, 'font-medium text-act-owner' => ! $isOut && $part->isLow(), 'text-mute' => ! $isOut && ! $part->isLow()]) }}>
    {{ $isOut ? __('parts.out_of_stock') : __($part->isLow() ? 'parts.only_left' : 'parts.left', ['qty' => App\Support\Quantity::format($part->qty_on_hand), 'unit' => $part->unit->name]) }}
</span>
