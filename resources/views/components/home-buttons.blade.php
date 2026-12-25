{{-- What the owner does most. Buying and selling can be a CNG or parts, so those two have a link for each. --}}
@php
    $tile = 'flex min-h-24 rounded-xl p-4 text-lg font-semibold text-white';
    $buttons = [
        ['home.got', 'money.receive', 'bg-act-receive'], ['home.gave', 'money.pay', 'bg-act-pay'],
        ['menu.expenses', 'expenses.new', 'bg-act-expense'], ['home.owner_took', 'money.owner', 'bg-act-owner'],
    ];
@endphp
<nav aria-label="{{ __('common.shortcuts') }}" class="grid grid-cols-2 gap-3 lg:grid-cols-3">
    @foreach ([['home.bought', 'buy', 'bg-act-buy'], ['home.sold', 'sell', 'bg-act-sell']] as [$label, $page, $color])
        <div class="{{ $tile }} {{ $color }} flex-col justify-between gap-2">
            <span>{{ __($label) }}</span>
            <span class="flex flex-wrap gap-2 text-base">
                @foreach (['cng', 'parts'] as $kind)
                    <a href="{{ route($kind.'.'.$page) }}" class="inline-flex min-h-11 items-center rounded-lg bg-black/20 px-3 hover:bg-black/30">{{ __('enums.division.'.$kind) }}</a>
                @endforeach
            </span>
        </div>
    @endforeach
    @foreach ($buttons as [$label, $route, $color])
        <a href="{{ route($route) }}" class="{{ $tile }} {{ $color }} items-end hover:brightness-90">{{ __($label) }}</a>
    @endforeach
</nav>
