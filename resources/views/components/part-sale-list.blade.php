{{-- Parts bills with their baki. Needs customer loaded. --}}
@props(['sales', 'sums'])
@if ($sales->isEmpty())
    <x-empty>{{ __('filters.no_rows') }}</x-empty>
@else
    <ul class="divide-y divide-line">
        @foreach ($sales as $sale)
            <li wire:key="part-sale-{{ $sale->id }}" class="flex items-center justify-between gap-4 py-3">
                <div class="min-w-0">
                    <a href="{{ route('parts.sales.show', $sale) }}" @class(['font-medium break-words text-brand-dark hover:underline', 'line-through' => $sale->isCancelled()])>{{ $sale->sale_no }}, {{ $sale->buyerName() }}</a>
                    <p class="text-sm text-mute">{{ $sale->date->format('d/m/Y') }}</p>
                </div>
                <div class="text-right whitespace-nowrap">
                    <p class="font-semibold tabular-nums">{{ App\Support\Money::format($sale->total) }}</p>
                    @unless (App\Support\Money::isZero($sums[$sale->id]['due']))<p class="text-sm"><span class="text-mute">{{ __('people.baki') }}</span> <span class="font-semibold text-act-pay tabular-nums">{{ App\Support\Money::format($sums[$sale->id]['due']) }}</span></p>@endunless
                </div>
            </li>
        @endforeach
    </ul>
@endif
