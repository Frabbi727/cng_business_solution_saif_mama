{{-- How much is waiting for the owner. Each count leads to its list further down. --}}
@props(['counts'])
@php
    $kinds = [
        'kisti' => [__('home.kisti_to_collect'), 'phone', true], 'low' => [__('home.low_stock'), 'parts', false],
        'loan' => [__('home.loan_due'), 'loans', true], 'lent' => [__('home.lent_due'), 'loans', true], 'missing' => [__('expenses.not_entered'), 'expenses', false], 'below' => [__('home.below_cost'), 'tag', true],
    ];
    $waiting = array_filter($counts);
@endphp
<section>
    <h2 class="mb-2 font-semibold">{{ __('home.to_do') }}</h2>
    @if ($waiting === [])
        <p class="flex items-center gap-2 rounded-lg border border-line bg-white px-4 py-3 font-medium text-brand-dark"><x-icon name="check" />{{ __('home.nothing_to_do') }}</p>
    @else
        <ul class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach ($waiting as $kind => $count)
                @php([$label, $icon, $isUrgent] = $kinds[$kind])
                <li><a href="#todo-{{ in_array($kind, ['low', 'below'], true) ? $kind : 'reminders' }}" @class(['flex h-full items-center gap-3 rounded-lg px-4 py-3', 'bg-act-pay/10 hover:bg-act-pay/15' => $isUrgent, 'bg-sun hover:brightness-97' => ! $isUrgent])>
                    <span @class(['text-3xl font-bold tabular-nums', 'text-act-pay' => $isUrgent, 'text-sun-ink' => ! $isUrgent])>{{ $count }}</span>
                    <span class="min-w-0 flex-1 text-sm leading-snug font-medium">{{ $label }}</span>
                    <x-icon :name="$icon" @class(['size-5 shrink-0 max-sm:hidden', 'text-act-pay' => $isUrgent, 'text-sun-ink' => ! $isUrgent]) />
                </a></li>
            @endforeach
        </ul>
    @endif
</section>
