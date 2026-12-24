@use('App\Support\Money')
@php($first = $payments->first())
<x-layouts.print :title="$first->receipt_no" :heading="__('people.money_receipt')" :$correctedOn :back="route('cng.contracts.show', $first->contract)">
    <div class="flex flex-wrap justify-between gap-4">
        <div class="min-w-0 break-words"><p class="font-semibold">{{ $first->contract->customer->name }}</p><p>{{ $first->contract->customer->phone }}</p></div>
        <p>{{ $first->date->format('d/m/Y') }}</p>
    </div>
    @foreach ($payments as $payment)
        <section class="border-t border-line pt-2">
            <p class="break-words"><span class="font-semibold">{{ $payment->receipt_no }}</span>, {{ $payment->contract->contract_no }}, {{ $payment->contract->unit->name() }}, {{ $payment->contract->unit->chassis_no }}</p>
            <dl>
                <x-bill-line :label="__('people.received_now')" :value="$payment->amount" strong />
                @if ($settlement = $settlements->get($payment->settlement_id))<x-bill-line :label="__('enums.adjustment_type.waiver')" :value="$settlement->amount" />@endif
                <x-bill-line :label="__('people.baki_on', ['date' => today()->format('d/m/Y')])" :value="$sums[$payment->contract_id]['due']" />
            </dl>
            @if ($payment->note && ! $payment->hasPrivateNote())<p class="break-words">{{ __('money.note') }}: {{ $payment->note }}</p>@endif
        </section>
    @endforeach
    @if ($payments->count() > 1)<dl class="border-t border-ink"><x-bill-line :label="__('people.total_received')" :value="Money::sum($payments->pluck('amount'))" strong /></dl>@endif
    <div class="mt-12 grid grid-cols-2 gap-12 text-center">
        <p class="border-t border-ink pt-1">{{ __('cng.customer_signature') }}</p>
        <p class="border-t border-ink pt-1">{{ __('cng.made_by', ['name' => $first->creator->name]) }}</p>
    </div>
</x-layouts.print>
