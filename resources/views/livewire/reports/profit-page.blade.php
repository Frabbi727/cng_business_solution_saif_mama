@use('App\Support\Money')
@use('App\Enums\AccountCode')
<div class="flex flex-col gap-4">
    <x-filter-bar :$preset :error="$dateError" />
    @if ($profit)
        <x-figures>
            <x-figure :label="__('reports.cng_profit')" :value="Money::format($profit['cng']['total'])" />
            <x-figure :label="__('reports.parts_profit')" :value="Money::format($profit['parts']['total'])" />
            <x-figure :label="__('reports.common_costs')" :value="Money::format($profit['common']['total'])" />
            <x-figure :label="__('reports.real_profit')" :value="Money::format($profit['total'])" :tone="str_starts_with($profit['total'], '-') ? 'bad' : 'good'" />
        </x-figures>
        <div class="flex flex-wrap items-center justify-between gap-3"><p class="max-w-2xl min-w-0 flex-1 basis-64 text-sm text-mute">{{ __('reports.profit_hint') }}</p><x-report-links :report="App\Enums\Report::Profit" :$from :$to /></div>
        <div class="grid items-start gap-4 lg:grid-cols-2">
            @foreach (['cng' => __('reports.cng_profit'), 'parts' => __('reports.parts_profit'), 'common' => __('reports.common_costs')] as $division => $title)
                @if ($profit[$division]['rows'] !== [])
                    <x-panel :$title wire:key="division-{{ $division }}">
                        <x-list-table>
                            <x-slot:head><th scope="col">{{ __('reports.column.name') }}</th><th scope="col" class="text-right">{{ __('money.amount') }}</th></x-slot:head>
                            @foreach ($profit[$division]['rows'] as $row)
                                <tr><td class="break-words">{{ $row['name'] }}</td><td class="text-right whitespace-nowrap tabular-nums">{{ Money::format($row['amount']) }}</td></tr>
                                @if ($row['code'] === AccountCode::DiscountGiven->value)
                                    <tr class="bg-page font-medium"><td>{{ __('reports.net_sales') }}</td><td class="text-right whitespace-nowrap tabular-nums">{{ Money::format(Money::sum(collect($profit[$division]['rows'])->whereIn('code', [AccountCode::CngSales->value, AccountCode::PartsSales->value, $row['code']])->pluck('amount'))) }}</td></tr>
                                @endif
                            @endforeach
                            <x-slot:foot><th scope="row">{{ $title }}</th><td class="text-right whitespace-nowrap tabular-nums">{{ Money::format($profit[$division]['total']) }}</td></x-slot:foot>
                        </x-list-table>
                    </x-panel>
                @endif
            @endforeach
            @if (count($months) > 1)
                <x-panel :title="__('reports.by_month')">
                    <x-list-table>
                        <x-slot:head><th scope="col">{{ __('expenses.month') }}</th><th scope="col" class="text-right">{{ __('reports.real_profit') }}</th></x-slot:head>
                        @foreach ($months as $month => $amount)
                            <tr><td class="tabular-nums">{{ substr($month, 5).'/'.substr($month, 0, 4) }}</td><td class="text-right whitespace-nowrap tabular-nums">{{ Money::format($amount) }}</td></tr>
                        @endforeach
                    </x-list-table>
                </x-panel>
            @endif
        </div>
    @endif
</div>
