{{-- The sales of one product, newest first, each at the price of its own bill. Profit is for the owner only. --}}
@props(['sales', 'unit'])
@use('App\Support\Money')
@if ($sales->isEmpty())
    <x-empty icon="tag">{{ __('parts.no_history') }}</x-empty>
@else
    <x-list-table>
        <x-slot:head>
            <th scope="col">{{ __('money.date') }}</th><th scope="col">{{ __('parts.bill') }}</th><th scope="col" class="text-right">{{ __('parts.quantity') }}</th><th scope="col" class="text-right">{{ __('parts.price_each') }}</th>
            @can('owner')<th scope="col" class="text-right">{{ __('parts.profit') }}</th>@endcan
        </x-slot:head>
        @foreach ($sales as $item)
            <tr wire:key="sale-{{ $item->id }}" class="tabular-nums">
                <td class="whitespace-nowrap">{{ $item->sale->date->format('d/m/Y') }}</td>
                <td><a href="{{ route('parts.sales.show', $item->sale) }}" class="font-medium text-brand-dark hover:underline">{{ $item->sale->sale_no }}</a></td>
                <td class="text-right whitespace-nowrap">{{ App\Support\Quantity::format($item->qty) }} <span class="text-mute">{{ $unit }}</span></td>
                <td class="text-right font-bold whitespace-nowrap">{{ Money::format(Money::share($item->line_total, '1', $item->qty)) }}</td>
                @can('owner')
                    @php($profit = Money::sub($item->line_total, $item->cost_total))
                    <td @class(['text-right font-semibold whitespace-nowrap', 'text-act-pay' => str_starts_with($profit, '-'), 'text-brand-dark' => ! str_starts_with($profit, '-')])>{{ str_starts_with($profit, '-') ? __('parts.loss').' ' : '' }}{{ Money::format(ltrim($profit, '-')) }}</td>
                @endcan
            </tr>
        @endforeach
    </x-list-table>
@endif
