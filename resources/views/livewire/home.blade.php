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
    @if ($month)
        <x-home-buttons />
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
        </x-card>
    @endif
    @if ($day)
        <x-card :title="__('home.today')">
            <dl class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
                <x-amount :label="__('home.sales')" :value="$day['sales']" class="text-xl" />
                <x-amount :label="__('home.part_sales')" :value="$day['part_sales']" class="text-xl" />
                <x-amount :label="__('home.money_in')" :value="$day['in']" class="text-xl" />
                <x-amount :label="__('home.money_out')" :value="$day['out']" class="text-xl" />
                <x-amount :label="__('people.total_baki')" :value="$baki" class="text-xl" />
                <x-amount :label="__('home.dena')" :value="$dena" class="text-xl" />
            </dl>
        </x-card>
    @endif
    @if ($month)
        <x-card :title="__('home.this_month')">
            <dl class="grid grid-cols-2 gap-4">
                <x-amount :label="__('home.month_profit')" :value="$month['profit']" class="text-xl" />
                <x-amount :label="__('home.daily_cost')" :value="$month['daily_cost']" class="text-xl" />
            </dl>
            <x-button variant="plain" class="mt-3" :href="route('reports.profit')">{{ __('home.see_profit') }}</x-button>
        </x-card>
    @endif
    @if ($toCollect)
        <x-card :title="__('home.kisti_to_collect')">
            <ul class="divide-y divide-line">
                @foreach ($toCollect as $id => $row)
                    @php($contract = $contracts[$id])
                    <li wire:key="collect-{{ $id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div class="min-w-0">
                            <a href="{{ route('cng.contracts.show', $contract) }}" class="font-medium break-words text-brand-dark hover:underline">{{ $contract->customer->name }}, {{ $contract->contract_no }}</a>
                            @unless (App\Support\Money::isZero($row['overdue']))<p class="text-act-pay">{{ __('cng.overdue') }} <span class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($row['overdue']) }}</span>, {{ Carbon\CarbonImmutable::parse($row['since'])->format('d/m/Y') }}</p>@endunless
                            @unless (App\Support\Money::isZero($row['today']))<p>{{ __('cng.due_today') }} <span class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($row['today']) }}</span></p>@endunless
                        </div>
                        <div class="flex gap-2">
                            <x-button variant="plain" href="tel:{{ $contract->customer->phone }}">{{ __('home.call') }}</x-button>
                            <x-button :href="route('money.receive', ['customer' => $contract->customer_id])">{{ __('menu.money_receive') }}</x-button>
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($toCollectCount > count($toCollect))<x-button variant="plain" class="mt-3" :href="route('cng.contracts', ['status' => 'overdue'])">{{ __('home.see_all', ['count' => $toCollectCount]) }}</x-button>@endif
        </x-card>
    @endif
    @if ($missing->isNotEmpty())
        <x-card :title="__('expenses.not_entered')">
            <ul class="divide-y divide-line">
                @foreach ($missing as $item)
                    <li wire:key="missing-{{ $item->id }}" class="flex justify-between gap-4 py-3"><span class="min-w-0 break-words">{{ $item->name }}</span><span class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($item->amount) }}</span></li>
                @endforeach
            </ul>
            <x-button class="mt-3" :href="route('expenses.monthly')">{{ __('menu.expenses_monthly') }}</x-button>
        </x-card>
    @endif
    @if ($lowStock->isNotEmpty())
        <x-card :title="__('home.low_stock')">
            <ul class="divide-y divide-line">
                @foreach ($lowStock as $part)
                    <li wire:key="low-{{ $part->id }}" class="flex justify-between gap-4 py-3"><a href="{{ route('parts.stock.show', $part) }}" class="min-w-0 break-words text-brand-dark hover:underline">{{ $part->fullName() }}</a><span class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Quantity::format($part->qty_on_hand) }} {{ $part->unit->name }}</span></li>
                @endforeach
            </ul>
            <x-button variant="plain" class="mt-3" :href="route('parts.stock')">{{ __('menu.parts_stock') }}</x-button>
        </x-card>
    @endif
    @if ($belowCost->isNotEmpty() || $partsBelowCost->isNotEmpty())
        <x-card :title="__('home.below_cost')">
            <ul class="divide-y divide-line">
                @foreach ($belowCost as $contract)
                    <li wire:key="below-{{ $contract->id }}" class="flex justify-between gap-4 py-3"><a href="{{ route('cng.contracts.show', $contract) }}" class="min-w-0 break-words text-brand-dark hover:underline">{{ $contract->contract_no }}, {{ $contract->customer->name }}</a><span class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($contract->netPrice()) }}</span></li>
                @endforeach
                @foreach ($partsBelowCost as $sale)
                    <li wire:key="parts-below-{{ $sale->id }}" class="flex justify-between gap-4 py-3"><a href="{{ route('parts.sales.show', $sale) }}" class="min-w-0 break-words text-brand-dark hover:underline">{{ $sale->sale_no }}, {{ $sale->buyerName() }}</a><span class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($sale->total) }}</span></li>
                @endforeach
            </ul>
        </x-card>
    @endif
    @unless ($month)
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
    @endunless
</div>
