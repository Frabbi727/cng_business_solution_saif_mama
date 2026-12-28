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
        <x-home-to-do :counts="[...$waiting, 'low' => $lowCount, 'below' => $belowCost->count() + $partsBelowCost->count()]" />
    @endif
    <x-reminders :groups="$reminders" :limit="5" id="todo-reminders" class="scroll-mt-18" />
    @if ($isOwner)<x-home-summary :$summary />@endif
    @php($notices = array_filter([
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
