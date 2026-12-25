@use('App\Support\Money')
<x-layouts.print :title="$sale->sale_no" :heading="__('parts.bill')" :$correctedOn :back="route('parts.sales.show', $sale)">
    <div class="flex flex-wrap justify-between gap-4">
        <div class="min-w-0 break-words"><p class="font-semibold">{{ $sale->buyerName() }}</p>@if ($sale->customer)<p>{{ $sale->customer->phone }}</p>@if ($sale->customer->address)<p>{{ $sale->customer->address }}</p>@endif @endif</div>
        <div><p class="font-semibold">{{ $sale->sale_no }}</p><p>{{ $sale->date->format('d/m/Y') }}</p></div>
    </div>
    <ul class="divide-y divide-line border-y border-line">
        @foreach ($sale->items as $item)
            <li class="flex break-inside-avoid items-start justify-between gap-4 py-2">
                <div class="min-w-0"><p class="font-medium break-words">{{ $item->part->fullName() }}</p>
                    <p class="tabular-nums">{{ App\Support\Quantity::format($item->qty) }} {{ $item->part->unit->name }} × {{ Money::format($item->unit_price) }}@unless (Money::isZero($item->discount_amount)), {{ __('cng.discount') }} {{ Money::format($item->discount_amount) }}@endunless</p></div>
                <p class="whitespace-nowrap tabular-nums">{{ Money::format(Money::add($item->line_total, $item->bill_discount_share)) }}</p>
            </li>
        @endforeach
    </ul>
    <dl class="divide-y divide-line">
        @unless (Money::isZero($sale->discount_amount))<x-bill-line :label="__('parts.bill_discount')" :value="$sale->discount_amount" />@endunless
        @foreach ($sale->charges as $charge)<x-bill-line :label="$charge->type->name" :value="$charge->amount" />@endforeach
        <x-bill-line :label="__('parts.total')" :value="$sale->total" strong />
        @unless (Money::isZero($sale->advance_used))<x-bill-line :label="__('parts.from_advance')" :value="$sale->advance_used" />@endunless
        <x-bill-line :label="__('parts.received')" :value="Money::sub($sums['paid'], $sale->advance_used)" />
        @unless (Money::isZero($sale->advance_kept))<x-bill-line :label="__('parts.kept_as_advance')" :value="$sale->advance_kept" />@endunless
        @unless (Money::isZero($sums['waived']))<x-bill-line :label="__('enums.adjustment_type.waiver')" :value="$sums['waived']" />@endunless
        @unless (Money::isZero($sums['returned']))<x-bill-line :label="__('parts.returned')" :value="$sums['returned']" />@endunless
        @unless (Money::isZero($sums['refunded']))<x-bill-line :label="__('parts.given_back')" :value="$sums['refunded']" />@endunless
        @if ($sale->customer)<x-bill-line :label="__('people.baki')" :value="$sums['due']" strong />@endif
    </dl>
    @if ($receivedIn = $sale->linesInWords(App\Enums\PaymentPurpose::Payment))<p class="break-words">{{ __('parts.paid_at_sale') }}: {{ $receivedIn }}</p>@endif
    @if ($sale->note)<p class="break-words">{{ __('money.note') }}: {{ $sale->note }}</p>@endif
    <div class="mt-12 grid grid-cols-2 gap-12 text-center">
        <p class="border-t border-ink pt-1">{{ __('cng.customer_signature') }}</p>
        <p class="border-t border-ink pt-1">{{ __('cng.made_by', ['name' => $sale->creator->name]) }}</p>
    </div>
</x-layouts.print>
