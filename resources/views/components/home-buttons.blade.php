{{-- What the owner does most. Buying and selling can be a CNG or Mobil, so those two have a link for each. --}}
@php
    $tile = 'flex min-h-20 items-center gap-3 rounded-lg border border-line bg-white p-4';
    $icon = 'grid size-9 shrink-0 place-items-center rounded-md bg-brand-pale text-brand';
@endphp
<nav aria-label="{{ __('common.shortcuts') }}" class="grid grid-cols-2 gap-3 lg:grid-cols-3">
    @foreach ([['home.bought', 'buy', 'parts'], ['home.sold', 'sell', 'cart']] as [$label, $page, $name])
        <div class="{{ $tile }}">
            <span class="{{ $icon }} max-sm:hidden"><x-icon :$name /></span>
            <div class="min-w-0 flex-1">
                <p class="font-medium">{{ __($label) }}</p>
                <p class="flex flex-wrap gap-x-4">
                    @foreach (['parts', 'cng'] as $kind)
                        <a href="{{ route($kind.'.'.$page) }}" class="inline-flex items-center text-sm font-medium text-brand-dark hover:underline pointer-coarse:min-h-control">{{ __('menu.'.$kind) }}</a>
                    @endforeach
                </p>
            </div>
        </div>
    @endforeach
    @foreach ([['home.got', 'money.receive', 'money'], ['home.gave', 'money.pay', 'swap'], ['menu.expenses', 'expenses.new', 'expenses'], ['home.owner_took', 'money.owner', 'person']] as [$label, $route, $name])
        <a href="{{ route($route) }}" class="{{ $tile }} hover:border-brand"><span class="{{ $icon }} max-sm:hidden"><x-icon :$name /></span><span class="font-medium">{{ __($label) }}</span></a>
    @endforeach
</nav>
