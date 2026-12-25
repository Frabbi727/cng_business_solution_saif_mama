{{-- The colour of one part of the money, the same in the bar and beside its row. --}}
@props(['part'])
<span aria-hidden="true" {{ $attributes->class(['mr-2 inline-block size-3 rounded-sm', ['received' => 'bg-brand', 'principal' => 'bg-act-receive', 'interest' => 'bg-act-sell', 'waived' => 'bg-field', 'due' => 'bg-act-pay'][$part]]) }}></span>
