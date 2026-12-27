{{-- Where an amount comes from and where it goes. --}}
@props(['from', 'to', 'amount'])
<div {{ $attributes->class('rounded-lg bg-page px-4 py-4') }}>
    <p class="text-center text-3xl font-bold tabular-nums">{{ $amount }}</p>
    <dl class="mt-3 grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-3">
        <div class="text-right"><dt class="text-sm text-mute">{{ __('money.from_account') }}</dt><dd class="font-semibold break-words">{{ $from }}</dd></div>
        <div aria-hidden="true"><x-icon name="arrow" class="text-brand" /></div>
        <div><dt class="text-sm text-mute">{{ __('money.to_account') }}</dt><dd class="font-semibold break-words">{{ $to }}</dd></div>
    </dl>
</div>
