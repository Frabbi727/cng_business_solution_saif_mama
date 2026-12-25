@props(['name', 'label', 'hint' => null])
<x-field :$name :$label :$hint reads inputmode="decimal" autocomplete="off" placeholder="৳" {{ $attributes->class('font-semibold tabular-nums') }} />
