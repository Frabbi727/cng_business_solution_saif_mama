@use('App\Support\Money')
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
        <x-panel :title="__('money.in_hand')">
            <div class="flex flex-wrap gap-px bg-line">
                @foreach ($accounts as $account)
                    <a wire:key="account-{{ $account->id }}" href="{{ route('money.accounts.statement', $account) }}" class="min-w-52 flex-1 bg-white px-4 py-3 hover:bg-brand-pale">
                        <span class="block text-sm break-words text-mute">{{ $account->name }}</span>
                        <span class="block text-xl font-semibold whitespace-nowrap tabular-nums">{{ Money::format($account->balance()) }}</span>
                    </a>
                @endforeach
            </div>
        </x-panel>
    @endif
    @if ($day)
        <x-panel :title="__('home.today')">
            <dl class="grid grid-cols-2 gap-x-6 gap-y-4 px-4 py-3 sm:grid-cols-3 lg:grid-cols-6">
                <x-figure :label="__('home.sales')" :value="Money::format($day['sales'])" />
                <x-figure :label="__('home.part_sales')" :value="Money::format($day['part_sales'])" />
                <x-figure :label="__('home.money_in')" :value="Money::format($day['in'])" tone="good" />
                <x-figure :label="__('home.money_out')" :value="Money::format($day['out'])" tone="bad" />
                <x-figure :label="__('people.total_baki')" :value="Money::format($baki)" />
                <x-figure :label="__('home.dena')" :value="Money::format($dena)" />
            </dl>
        </x-panel>
    @endif
    @if ($month)
        <x-panel :title="__('home.this_month')">
            <x-slot:actions><a href="{{ route('reports.profit') }}" class="text-sm font-medium text-brand-dark hover:underline">{{ __('home.see_profit') }}</a></x-slot:actions>
            <dl class="flex flex-wrap gap-x-12 gap-y-3 px-4 py-3">
                <x-figure :label="__('home.month_profit')" :value="Money::format($month['profit'])" :tone="str_starts_with($month['profit'], '-') ? 'bad' : 'good'" />
                <x-figure :label="__('home.daily_cost')" :value="Money::format($month['daily_cost'])" />
            </dl>
        </x-panel>
    @endif
    @if ($toCollect)
        <x-panel :title="__('home.kisti_to_collect')">
            @if ($toCollectCount > count($toCollect))<x-slot:actions><a href="{{ route('cng.contracts', ['status' => 'overdue']) }}" class="text-sm font-medium text-brand-dark hover:underline">{{ __('home.see_all', ['count' => $toCollectCount]) }}</a></x-slot:actions> @endif
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('people.customer') }}</th>
                    <th scope="col" class="max-sm:hidden">{{ __('reports.column.since') }}</th>
                    <th scope="col" class="text-right">{{ __('cng.overdue') }}</th>
                    <th scope="col" class="text-right max-sm:hidden">{{ __('cng.due_today') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </x-slot:head>
                @foreach ($toCollect as $id => $row)
                    @php($contract = $contracts[$id])
                    @php($isLate = ! Money::isZero($row['overdue']))
                    <tr wire:key="collect-{{ $id }}">
                        <td>
                            <a href="{{ route('cng.contracts.show', $contract) }}" class="font-medium break-words text-brand-dark hover:underline">{{ $contract->customer->name }}</a>
                            <p class="text-sm text-mute">{{ $contract->contract_no }}</p>
                            @unless (Money::isZero($row['today']))<p class="text-sm sm:hidden">{{ __('cng.due_today') }} {{ Money::format($row['today']) }}</p>@endunless
                        </td>
                        <td class="whitespace-nowrap text-mute tabular-nums max-sm:hidden">@if ($isLate){{ Carbon\CarbonImmutable::parse($row['since'])->format('d/m/Y') }}@endif</td>
                        <td class="text-right font-semibold whitespace-nowrap text-act-pay tabular-nums">@if ($isLate){{ Money::format($row['overdue']) }}@endif</td>
                        <td class="text-right font-semibold whitespace-nowrap tabular-nums max-sm:hidden">@unless (Money::isZero($row['today'])){{ Money::format($row['today']) }}@endunless</td>
                        <x-row-actions>
                            <x-icon-button icon="phone" href="tel:{{ $contract->customer->phone }}" :label="__('home.call').' '.$contract->customer->name" />
                            <x-icon-button icon="money" :href="route('money.receive', ['customer' => $contract->customer_id])" :label="__('menu.money_receive').': '.$contract->customer->name" />
                        </x-row-actions>
                    </tr>
                @endforeach
            </x-list-table>
        </x-panel>
    @endif
    @php($notices = array_filter([
        'missing' => $missing->isEmpty() ? null : [__('expenses.not_entered'), route('expenses.monthly'), __('menu.expenses_monthly'), $missing->map(fn ($item) => [$item->name, null, Money::format($item->amount)])],
        'low' => $lowStock->isEmpty() ? null : [__('home.low_stock'), route('parts.stock', ['show' => 'low']), __('menu.parts_stock'), $lowStock->map(fn ($part) => [$part->fullName(), route('parts.stock.show', $part), App\Support\Quantity::format($part->qty_on_hand).' '.$part->unit->name])],
        'below' => $belowCost->isEmpty() && $partsBelowCost->isEmpty() ? null : [__('home.below_cost'), null, null, collect([
            ...$partsBelowCost->map(fn ($sale) => [$sale->sale_no.', '.$sale->buyerName(), route('parts.sales.show', $sale), Money::format($sale->total)]),
            ...$belowCost->map(fn ($contract) => [$contract->contract_no.', '.$contract->customer->name, route('cng.contracts.show', $contract), Money::format($contract->netPrice())]),
        ])],
    ]))
    @if ($notices)
        <div class="grid items-start gap-4 lg:grid-cols-2">
            @foreach ($notices as $key => [$title, $address, $link, $rows])
                <x-panel :$title wire:key="notice-{{ $key }}">
                    @if ($address)<x-slot:actions><a href="{{ $address }}" class="text-sm font-medium text-brand-dark hover:underline">{{ $link }}</a></x-slot:actions> @endif
                    <table class="w-full"><tbody class="divide-y divide-line">
                        @foreach ($rows as [$name, $page, $value])
                            <tr class="hover:bg-page"><td class="px-4 py-2.5 break-words">@if ($page)<a href="{{ $page }}" class="font-medium text-brand-dark hover:underline">{{ $name }}</a>@else{{ $name }}@endif</td><td class="px-4 py-2.5 text-right font-semibold whitespace-nowrap tabular-nums">{{ $value }}</td></tr>
                        @endforeach
                    </tbody></table>
                </x-panel>
            @endforeach
        </div>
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
