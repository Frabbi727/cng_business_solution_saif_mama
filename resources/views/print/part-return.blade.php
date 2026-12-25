@use('App\Support\Money')
@php($sale = $return->partSale)
<x-layouts.print :title="__('parts.return_slip')" :heading="__('parts.return_slip')" :$correctedOn :back="$sale ? route('parts.sales.show', $sale) : route('home')">
    <div class="flex flex-wrap justify-between gap-4">
        <div class="min-w-0 break-words"><p class="font-semibold">{{ $sale?->buyerName() ?? __('parts.walk_in') }}</p>@if ($sale?->customer)<p>{{ $sale->customer->phone }}</p>@endif</div>
        <div><p>{{ $return->date->format('d/m/Y') }}</p>@if ($sale)<p>{{ __('parts.bill') }}: <span class="font-semibold">{{ $sale->sale_no }}</span></p>@endif</div>
    </div>
    <ul class="divide-y divide-line border-y border-line">
        @foreach ($return->items as $item)
            <li class="flex break-inside-avoid items-start justify-between gap-4 py-2">
                <div class="min-w-0"><p class="font-medium break-words">{{ $item->part->fullName() }}</p><p class="tabular-nums">{{ App\Support\Quantity::format($item->qty) }} {{ $item->part->unit->name }}</p></div>
                <p class="whitespace-nowrap tabular-nums">{{ Money::format($item->value) }}</p>
            </li>
        @endforeach
    </ul>
    <dl class="divide-y divide-line">
        <x-bill-line :label="__('parts.return_value')" :value="$return->value" strong />
        @unless (Money::isZero(Money::sub($return->value, $return->refund)))<x-bill-line :label="__('parts.off_baki')" :value="Money::sub($return->value, $return->refund)" />@endunless
        <x-bill-line :label="__('parts.given_back')" :value="$return->refund" />
    </dl>
    <div class="mt-12 grid grid-cols-2 gap-12 text-center">
        <p class="border-t border-ink pt-1">{{ __('cng.customer_signature') }}</p>
        <p class="border-t border-ink pt-1">{{ __('cng.made_by', ['name' => $return->creator->name]) }}</p>
    </div>
</x-layouts.print>
