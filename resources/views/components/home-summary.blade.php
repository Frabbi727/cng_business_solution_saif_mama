{{-- How the shop did today, this month or this year. Pair with App\Livewire\Home. --}}
@props(['summary'])
@use('App\Enums\HomePeriod')
@use('App\Support\Money')
@use('App\Support\Quantity')
@php
    ['period' => $period, 'days' => $days, 'now' => $now, 'before' => $before, 'chart' => $chart] = $summary;
    $beforeLabel = $period->beforeLabel();
    $isLoss = fn (string $amount): bool => str_starts_with($amount, '-');
    $products = $summary['products']->map(fn (object $row): array => [
        $summary['parts'][$row->part_id]->fullName(), route('parts.stock.show', $row->part_id), $row->amount,
        Quantity::format($row->qty).' '.$summary['parts'][$row->part_id]->unit->name.', '.__($isLoss($row->profit) ? 'home.loss_of' : 'home.profit_of', ['amount' => Money::format(ltrim($row->profit, '-'))]), $isLoss($row->profit),
    ])->all();
    $people = fn (object $rows, object $names, array $owed, string $route, string $text): array => $rows->map(fn (object $row): array => [
        $names[$row->id], route($route, $row->id), $row->amount,
        Money::compare($owed[$row->id], '0') > 0 ? __($text, ['amount' => Money::format($owed[$row->id])]) : __('home.nothing_owed'), Money::compare($owed[$row->id], '0') > 0,
    ])->all();
@endphp
<section class="rounded-lg border border-line bg-white">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3">
        <h2 class="text-lg font-semibold">{{ __('home.summary') }} <span class="text-sm font-normal whitespace-nowrap text-mute tabular-nums">{{ $days[0]->equalTo($days[1]) ? '' : $days[0]->format('d/m/Y').' - ' }}{{ $days[1]->format('d/m/Y') }}</span></h2>
        <div role="group" aria-label="{{ __('home.summary') }}" class="flex rounded-md bg-page p-1 max-sm:w-full">
            @foreach (HomePeriod::cases() as $choice)
                <button type="button" wire:key="period-{{ $choice->value }}" wire:click="$set('period', '{{ $choice->value }}')" aria-pressed="{{ $choice === $period ? 'true' : 'false' }}"
                    class="min-h-control flex-1 rounded px-4 font-medium whitespace-nowrap hover:text-brand-dark aria-pressed:bg-brand aria-pressed:text-white">{{ $choice->label() }}</button>
            @endforeach
        </div>
    </div>
    <div wire:loading.class="opacity-50" wire:target="$set" class="flex flex-col gap-6 p-4">
        <dl @class(['grid grid-cols-2 gap-x-6 gap-y-5', 'lg:grid-cols-3' => $period === HomePeriod::Today, 'lg:grid-cols-4' => $period !== HomePeriod::Today])>
            <x-compared-figure :label="__('home.all_sales')" :now="$now['all_sales']" :before="$before['all_sales']" :$beforeLabel large class="max-lg:col-span-2" />
            @if ($period !== HomePeriod::Today)
                <x-compared-figure :label="__('home.month_profit')" :now="$now['profit']" :before="$before['profit']" :$beforeLabel large class="max-lg:col-span-2">
                    <dd><a href="{{ route('reports.profit') }}" class="text-sm font-medium text-brand-dark hover:underline">{{ __('home.see_profit') }}</a></dd>
                </x-compared-figure>
            @endif
            <x-figure :label="__('home.sales')" :value="Money::format($now['sales'])" />
            <x-figure :label="__('home.part_sales')" :value="Money::format($now['part_sales'])" />
            <x-compared-figure :label="__('home.money_in')" :now="$now['in']" :before="$before['in']" :$beforeLabel neutral />
            <x-compared-figure :label="__('home.money_out')" :now="$now['out']" :before="$before['out']" :$beforeLabel neutral />
            <x-compared-figure :label="__('home.expenses')" :now="$now['expenses']" :before="$before['expenses']" :$beforeLabel :more-is-good="false" />
            @if ($summary['dailyCost'] !== null)<x-figure :label="__('home.daily_cost')" :value="Money::format($summary['dailyCost'])" />@endif
        </dl>
        <x-column-chart :title="$chart['title']" :series="$chart['series']" :rows="$chart['rows']" :empty="__('home.no_sales_yet')" wire:key="chart-{{ $period->value }}" class="border-t border-line pt-4" />
        <div class="grid gap-x-8 gap-y-6 border-t border-line pt-4 lg:grid-cols-3">
            <x-top-list :title="__('home.top_products')" :rows="$products" :empty="__('home.no_sales_yet')" />
            <x-top-list :title="__('home.top_customers')" :rows="$people($summary['customers'], $summary['customerNames'], $summary['customerBaki'], 'people.customers.show', 'home.owes_us')" :empty="__('home.no_sales_yet')" />
            <x-top-list :title="__('home.top_suppliers')" :rows="$people($summary['suppliers'], $summary['supplierNames'], $summary['supplierDena'], 'people.suppliers.show', 'home.we_owe')" :empty="__('home.no_purchases_yet')" />
        </div>
    </div>
</section>
