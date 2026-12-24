@php($pages = collect($menu)->reject(fn ($item) => $item['route'] === 'home')->flatMap(fn ($item) => $item['children'] ?: [$item]))
<div class="flex flex-col gap-4">
    <h2 class="text-2xl font-semibold">{{ __('common.welcome', ['name' => auth()->user()->name]) }}</h2>
    @if ($problems)
        <section role="alert" class="rounded-xl border border-act-pay bg-act-pay/10 p-4 sm:p-5">
            <h3 class="text-lg font-semibold text-act-pay">{{ __('money.check_failed') }}</h3>
            <p>{{ __('money.check_failed_hint') }}</p>
            <ul class="mt-2 list-disc pl-5">
                @foreach (array_slice($problems, 0, 10) as $problem)
                    <li>{{ $problem }}</li>
                @endforeach
            </ul>
            <x-button variant="plain" class="mt-3" wire:click="checkAgain">{{ __('money.check_again') }}</x-button>
        </section>
    @endif
    @if ($accounts->isNotEmpty())
        <x-card :title="__('money.in_hand')">
            <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($accounts as $account)
                    <li wire:key="account-{{ $account->id }}">
                        <a href="{{ route('money.accounts.statement', $account) }}" class="flex min-h-20 flex-col justify-between rounded-xl border border-line p-4 hover:bg-brand-pale">
                            <span class="font-medium break-words">{{ $account->name }}</span>
                            <span class="text-2xl font-bold tabular-nums">{{ App\Support\Money::format($account->balance()) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            <x-button class="mt-4" :href="route('money.owner')">{{ __('enums.money_entry_type.owner_out') }}</x-button>
        </x-card>
    @endif
    <x-card :title="$pages->isEmpty() ? null : __('common.shortcuts')">
        @if ($pages->isEmpty())
            <x-empty>{{ __('common.nothing_yet') }}</x-empty>
        @else
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
                @foreach ($pages as $page)
                    <a href="{{ route($page['route']) }}" @class(['flex min-h-24 items-end rounded-xl p-4 text-lg font-semibold text-white hover:brightness-90', ['bg-act-buy', 'bg-act-sell', 'bg-act-receive', 'bg-act-pay', 'bg-act-expense', 'bg-act-owner'][$loop->index % 6]])>{{ $page['label'] }}</a>
                @endforeach
            </div>
        @endif
    </x-card>
</div>
