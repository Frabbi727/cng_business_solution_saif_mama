{{-- One earlier purchase of a product, in a line. --}}
@props(['item', 'unit'])
<p class="flex flex-wrap items-baseline justify-between gap-x-4">
    <span class="min-w-0 break-words">{{ $item->purchase->date->format('d/m/Y') }}, {{ $item->purchase->supplier->name }}</span>
    <span class="tabular-nums">{{ App\Support\Quantity::format($item->qty) }} {{ $unit }}, <strong class="font-semibold">{{ __('parts.each', ['amount' => App\Support\Money::format(App\Services\PurchasePreview::each($item->line_total, $item->qty))]) }}</strong></span>
</p>
