{{-- A figure now and after the purchase, on the dark panel. --}}
@props(['label', 'before', 'after' => null, 'large' => false, 'bad' => false])
<div>
    <dt class="text-sm text-white/80">{{ $label }}</dt>
    <dd class="flex flex-wrap items-baseline gap-x-2 tabular-nums">
        <span class="whitespace-nowrap text-white/80">{{ $before }}</span>
        <span aria-hidden="true">→</span><span class="sr-only">{{ __('parts.becomes') }}</span>
        <span @class(['font-bold whitespace-nowrap', 'text-3xl' => $large, 'text-xl' => ! $large, 'rounded bg-white px-2 text-act-pay' => $bad])>{{ $after ?? '—' }}</span>
    </dd>
</div>
