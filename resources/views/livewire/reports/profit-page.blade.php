@use('App\Support\Money')
<div class="flex flex-col gap-4">
    <x-filter-bar :$preset :error="$dateError" />
    @if ($profit)
        <x-card>
            <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-amount :label="__('reports.cng_profit')" :value="$profit['cng']['total']" class="text-xl" />
                <x-amount :label="__('reports.parts_profit')" :value="$profit['parts']['total']" class="text-xl" />
                <x-amount :label="__('reports.common_costs')" :value="$profit['common']['total']" class="text-xl" />
                <x-amount :label="__('reports.real_profit')" :value="$profit['total']" class="text-2xl" />
            </dl>
            <p class="my-3 text-sm text-mute">{{ __('reports.profit_hint') }}</p>
            <x-report-links :report="App\Enums\Report::Profit" :$from :$to />
        </x-card>
        @foreach (['cng' => __('reports.cng_profit'), 'parts' => __('reports.parts_profit'), 'common' => __('reports.common_costs')] as $division => $title)
            @if ($profit[$division]['rows'] !== [])
                <x-card :$title wire:key="division-{{ $division }}">
                    <dl class="divide-y divide-line">
                        @foreach ($profit[$division]['rows'] as $row)
                            <x-bill-line :label="$row['name']" :value="$row['amount']" />
                            @if ($row['code'] === App\Enums\AccountCode::DiscountGiven->value)
                                <x-bill-line :label="__('reports.net_sales')" :value="Money::sum(collect($profit[$division]['rows'])->whereIn('code', [App\Enums\AccountCode::CngSales->value, App\Enums\AccountCode::PartsSales->value, $row['code']])->pluck('amount'))" />
                            @endif
                        @endforeach
                        <x-bill-line :label="$title" :value="$profit[$division]['total']" strong />
                    </dl>
                </x-card>
            @endif
        @endforeach
        @if (count($months) > 1)
            <x-card :title="__('reports.by_month')">
                <dl class="divide-y divide-line">
                    @foreach ($months as $month => $amount)
                        <x-bill-line :label="substr($month, 5).'/'.substr($month, 0, 4)" :value="$amount" />
                    @endforeach
                </dl>
            </x-card>
        @endif
    @endif
</div>
