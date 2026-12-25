{{-- Mobil bills as a table, without the block around it. Hide the customer on the customer's own page. --}}
@props(['sales', 'sums', 'withCustomer' => true])
@if ($sales->isEmpty())
    <x-empty icon="cart">{{ __('common.no_entries') }}</x-empty>
@else
    <x-list-table>
        <x-slot:head>
            <th scope="col">{{ __('parts.bill') }}</th>
            <th scope="col" class="max-sm:hidden">{{ __('money.date') }}</th>
            @if ($withCustomer)<th scope="col">{{ __('people.customer') }}</th>@endif
            <th scope="col" class="text-right">{{ __('parts.total') }}</th>
            <th scope="col" class="text-right max-md:hidden">{{ __('people.paid') }}</th>
            <th scope="col" class="text-right max-sm:hidden">{{ __('people.baki') }}</th>
            <th scope="col" class="max-sm:hidden"><span class="sr-only">{{ __('common.actions') }}</span></th>
        </x-slot:head>
        @foreach ($sales as $sale)
            @php($owes = ! App\Support\Money::isZero($sums[$sale->id]['due']))
            <tr wire:key="part-sale-{{ $sale->id }}">
                <td>
                    <a href="{{ route('parts.sales.show', $sale) }}" @class(['font-medium whitespace-nowrap text-brand-dark hover:underline', 'line-through' => $sale->isCancelled()])>{{ $sale->sale_no }}</a>
                    <p class="text-sm text-mute sm:hidden">{{ $sale->date->format('d/m/Y') }}</p>
                </td>
                <td class="whitespace-nowrap text-mute tabular-nums max-sm:hidden">{{ $sale->date->format('d/m/Y') }}</td>
                @if ($withCustomer)<td class="break-words">{{ $sale->buyerName() }}</td>@endif
                <td class="text-right whitespace-nowrap tabular-nums">
                    <span class="font-semibold">{{ App\Support\Money::format($sale->total) }}</span>
                    @if ($owes)<p class="text-sm text-act-pay sm:hidden">{{ __('people.baki') }} {{ App\Support\Money::format($sums[$sale->id]['due']) }}</p>@endif
                </td>
                <td class="text-right whitespace-nowrap tabular-nums max-md:hidden">{{ App\Support\Money::format(App\Support\Money::sub($sums[$sale->id]['paid'], $sums[$sale->id]['refunded'])) }}</td>
                <td @class(['text-right whitespace-nowrap tabular-nums max-sm:hidden', 'font-semibold text-act-pay' => $owes, 'text-mute' => ! $owes])>{{ App\Support\Money::format($sums[$sale->id]['due']) }}</td>
                <td class="w-px py-1! max-sm:hidden"><div class="flex justify-end">
                    <x-icon-button icon="eye" :href="route('parts.sales.show', $sale)" :label="__('common.view').' '.$sale->sale_no" />
                    @unless ($sale->isCancelled())<x-icon-button icon="print" :href="route('print.part-sales', $sale)" :label="__('common.print').' '.$sale->sale_no" />@endunless
                </div></td>
            </tr>
        @endforeach
    </x-list-table>
@endif
