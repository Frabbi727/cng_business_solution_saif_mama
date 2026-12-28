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
    @if ($isOwner)
        <x-home-buttons />
        <x-home-right-now :$accounts :$inHand :$baki :$dena :loans="$loansOwed" :$lent />
        <x-home-to-do :counts="['kisti' => $toCollectCount, 'loan' => $loansDue->count(), 'lent' => $lentDue->count(), 'low' => $lowCount, 'missing' => $missing->count(), 'below' => $belowCost->count() + $partsBelowCost->count()]" />
        <x-home-summary :$summary />
    @endif
    @if ($toCollect)
        <x-panel :title="__('home.kisti_to_collect')" id="todo-kisti" class="scroll-mt-18">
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
        'loan' => $loansDue->isEmpty() ? null : [__('home.loan_due'), route('loans.taken'), __('menu.loans_taken'), $loansDue->take(10)->map(fn ($row) => [$row['loan']->name.', '.Carbon\CarbonImmutable::parse($row['due_date'])->format('d/m/Y'), route('loans.taken.show', $row['loan']), Money::format($row['amount'])])],
        'lent' => $lentDue->isEmpty() ? null : [__('home.lent_due'), route('loans.lent'), __('loans.lent'), $lentDue->take(10)->map(fn ($row) => [$row['lending']->borrower->name.', '.$row['lending']->return_date->format('d/m/Y'), route('loans.lent.borrowers.show', $row['lending']->borrower_id), Money::format($row['left'])])],
        'missing' => $missing->isEmpty() ? null : [__('expenses.not_entered'), route('expenses.monthly'), __('menu.expenses_monthly'), $missing->map(fn ($item) => [$item->name, null, Money::format($item->amount)])],
        'low' => $lowStock->isEmpty() ? null : [__('home.low_stock'), route('parts.buy'), __('menu.parts_buy'), $lowStock->map(fn ($part) => [$part->fullName(), route('parts.stock.show', $part), App\Support\Quantity::format($part->qty_on_hand).' '.$part->unit->name])],
        'below' => $belowCost->isEmpty() && $partsBelowCost->isEmpty() ? null : [__('home.below_cost'), null, null, collect([
            ...$partsBelowCost->map(fn ($sale) => [$sale->sale_no.', '.$sale->buyerName(), route('parts.sales.show', $sale), Money::format($sale->total)]),
            ...$belowCost->map(fn ($contract) => [$contract->contract_no.', '.$contract->customer->name, route('cng.contracts.show', $contract), Money::format($contract->netPrice())]),
        ])],
    ]))
    @if ($notices)
        <div class="grid items-start gap-4 lg:grid-cols-2">
            @foreach ($notices as $key => [$title, $address, $link, $rows])
                <x-panel :$title id="todo-{{ $key }}" class="scroll-mt-18" wire:key="notice-{{ $key }}">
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
    @unless ($isOwner)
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
