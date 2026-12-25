{{-- Everything the customer pays, divided by size. The rows beside it say the same in words. --}}
@props(['parts'])
<div aria-hidden="true" {{ $attributes->class('flex h-3 gap-0.5 overflow-hidden rounded-full') }}>
    @foreach ($parts as $part => $amount)
        @if (App\Support\Money::compare($amount, '0') > 0)<span class="{{ ['received' => 'bg-brand', 'principal' => 'bg-act-receive', 'interest' => 'bg-act-sell', 'waived' => 'bg-field', 'due' => 'bg-act-pay'][$part] }}" style="flex: {{ $amount }} 0 3px"></span>@endif
    @endforeach
</div>
