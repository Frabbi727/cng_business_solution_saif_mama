@use('App\Support\Money')
@php($first = $payments->first())
<x-layouts.print :title="$first->receipt_no" :heading="__('people.money_receipt')" :$correctedOn :back="$first->part_sale_id === null ? route('cng.contracts.show', $first->contract) : route('parts.sales.show', $first->partSale)">
    <div class="flex flex-wrap justify-between gap-4">
        <div class="min-w-0 break-words"><p class="font-semibold">{{ $first->bill()->customer->name }}</p><p>{{ $first->bill()->customer->phone }}</p></div>
        <p>{{ $first->date->format('d/m/Y') }}</p>
    </div>
    @foreach ($payments as $payment)
        @php($position = $positions[$payment->contract_id] ?? null)
        @php($due = ($position ?? $saleSums[$payment->part_sale_id])['due'])
        <section class="border-t border-line pt-2">
            <p class="break-words"><span class="font-semibold">{{ $payment->receipt_no }}</span>, {{ $payment->contract ? $payment->contract->contract_no.', '.$payment->contract->unit->name().', '.$payment->contract->unit->chassis_no : __('enums.item_type.part_sale').' '.$payment->partSale->sale_no }}</p>
            <dl>
                <x-bill-line :label="__('people.received_now')" :value="$payment->amount" strong />
                @foreach ($covered[$payment->contract_id][$payment->id] ?? [] as $part)
                    <x-bill-line :label="__('cng.receipt_kisti', ['number' => $part['number'], 'date' => Carbon\CarbonImmutable::parse($part['due_date'])->format('d/m/Y')])" :value="$part['amount']" />
                @endforeach
                @if ($settlement = $settlements->get($payment->settlement_id))<x-bill-line :label="__('enums.adjustment_type.waiver')" :value="$settlement->amount" />@endif
            </dl>
            <dl class="mt-2 rounded-lg border border-ink px-4 py-2">
                <x-bill-line :label="__('people.baki_on', ['date' => today()->format('d/m/Y')])" :value="$due" strong />
                @if ($position)
                    @unless (Money::isZero($position['overdue']))<x-bill-line :label="__('cng.overdue')" :value="$position['overdue']" />@endunless
                    @unless (Money::isZero($position['today']))<x-bill-line :label="__('cng.due_today')" :value="$position['today']" />@endunless
                    @if ($position['next'])<x-bill-line :label="__('cng.receipt_next', ['date' => Carbon\CarbonImmutable::parse($position['next']['date'])->format('d/m/Y')])" :value="$position['next']['amount']" strong />@endif
                @endif
            </dl>
            @if ($payment->contract?->status === App\Enums\ContractStatus::Closed)<p class="mt-2 font-semibold">{{ __('cng.receipt_all_paid') }}</p>@endif
            @if ($payment->note && ! $payment->hasPrivateNote())<p class="break-words">{{ __('money.note') }}: {{ $payment->note }}</p>@endif
        </section>
    @endforeach
    @if ($payments->count() > 1)<dl class="border-t border-ink"><x-bill-line :label="__('people.total_received')" :value="Money::sum($payments->pluck('amount'))" strong /></dl>@endif
    <div class="mt-12 grid grid-cols-2 gap-12 text-center">
        <p class="border-t border-ink pt-1">{{ __('cng.customer_signature') }}</p>
        <p class="border-t border-ink pt-1">{{ __('cng.made_by', ['name' => $first->creator->name]) }}</p>
    </div>
</x-layouts.print>
