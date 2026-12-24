@props(['name', 'label', 'hint' => null])
<x-field :$name :$label :$hint inputmode="decimal" autocomplete="off" placeholder="৳" {{ $attributes->class('text-xl font-semibold tabular-nums') }} />
