{{-- What there is at this moment: money in hand, and what is owed both ways. The loudest block of Home. --}}
@props(['accounts', 'inHand', 'baki', 'dena', 'loans' => '0', 'lent' => '0'])
@use('App\Support\Money')
<section aria-label="{{ __('home.right_now') }}" class="grid gap-4 rounded-lg bg-brand-dark p-4 text-white sm:p-5 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-center">
    <div class="min-w-0">
        <h2 class="text-sm text-white/80">{{ __('home.all_in_hand') }}</h2>
        <p class="text-4xl font-bold whitespace-nowrap tabular-nums">{{ Money::format($inHand) }}</p>
        <ul class="mt-2 -ml-2 flex flex-wrap gap-x-2">
            @foreach ($accounts as ['account' => $account, 'balance' => $balance])
                <li wire:key="account-{{ $account->id }}"><a href="{{ route('money.accounts.statement', $account) }}" class="inline-flex flex-wrap items-center gap-x-2 rounded-md px-2 py-1 hover:bg-white/10 focus-visible:outline-white pointer-coarse:min-h-control">
                    <span class="break-words text-white/80">{{ $account->name }}</span><span class="font-semibold whitespace-nowrap tabular-nums">{{ Money::format($balance) }}</span>
                </a></li>
            @endforeach
        </ul>
    </div>
    <dl class="grid grid-cols-2 gap-6 border-t border-white/25 pt-4 lg:border-t-0 lg:border-l lg:pt-0 lg:pl-6">
        @foreach ([[__('people.total_baki'), $baki], [__('home.dena'), $dena], ...(Money::isZero($loans) ? [] : [[__('loans.we_owe'), $loans]]), ...(Money::isZero($lent) ? [] : [[__('loans.lent'), $lent]])] as [$label, $amount])
            <div><dt class="text-sm text-white/80">{{ $label }}</dt><dd class="text-xl font-bold whitespace-nowrap tabular-nums">{{ Money::format($amount) }}</dd></div>
        @endforeach
    </dl>
</section>
