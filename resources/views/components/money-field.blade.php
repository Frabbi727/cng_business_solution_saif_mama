{{-- An amount to type. The lead one is what the page is about. --}}
@props(['name', 'label', 'hint' => null, 'lead' => false])
<x-field :$name :$label :$hint reads inputmode="decimal" autocomplete="off" placeholder="৳" {{ $attributes->class(['font-semibold tabular-nums', 'h-14 text-2xl' => $lead]) }} />
