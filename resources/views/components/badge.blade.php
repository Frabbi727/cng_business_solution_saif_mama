{{-- The state of something, in one or two words. Red is owed or stopped, amber is worth a look, green is settled. --}}
@props(['tone' => 'quiet'])
<span {{ $attributes->class(['inline-flex items-center rounded-full px-2.5 py-0.5 text-sm font-medium whitespace-nowrap', [
    'good' => 'bg-brand-pale text-brand-dark', 'warn' => 'bg-sun text-sun-ink', 'bad' => 'bg-act-pay/10 text-act-pay', 'quiet' => 'bg-page text-mute',
][$tone]]) }}>{{ $slot }}</span>
