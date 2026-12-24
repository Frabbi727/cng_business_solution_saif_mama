@use('App\Support\Money')
<x-layouts.print :title="$contract->contract_no" :heading="__('cng.sale_contract')" :$correctedOn :back="route('cng.contracts.show', $contract)">
    <div class="grid gap-4 sm:grid-cols-2 print:grid-cols-2">
        <div class="break-words">
            <p class="font-semibold">{{ $contract->customer->name }}</p>
            <p>{{ $contract->customer->phone }}</p>
            @if ($contract->customer->address)<p>{{ $contract->customer->address }}</p>@endif
            @if ($contract->customer->nid)<p>{{ __('people.nid') }}: {{ $contract->customer->nid }}</p>@endif
        </div>
        <div class="break-words sm:text-right print:text-right">
            <p class="font-semibold">{{ $contract->contract_no }}</p>
            <p>{{ $contract->date->format('d/m/Y') }}</p>
            @if ($contract->status === App\Enums\ContractStatus::Returned)<p class="font-semibold">{{ $contract->status->label() }}</p>@endif
        </div>
    </div>
    <p class="border-y border-line py-3 break-words"><span class="font-semibold">{{ $contract->unit->name() }}</span><br>{{ __('cng.chassis_no') }}: {{ $contract->unit->chassis_no }}<br>{{ __('cng.engine_no') }}: {{ $contract->unit->engine_no }}</p>
    <dl class="divide-y divide-line">
        <x-bill-line :label="__('cng.sale_price')" :value="$contract->sale_price" />
        @unless (Money::isZero($contract->discount_amount))<x-bill-line :label="__('cng.discount')" :value="$contract->discount_amount" />@endunless
        <x-bill-line :label="__('cng.paid_at_sale')" :value="$contract->down_payment" />
        @if ($contract->tenure_months > 0)
            <x-bill-line :label="__('cng.principal')" :value="$contract->principal" />
            <x-bill-line :label="__('cng.interest')" :value="$contract->interest_total" />
            @unless (Money::isZero($position['charged']))<x-bill-line :label="__('enums.adjustment_type.charge')" :value="$position['charged']" />@endunless
            @unless (Money::isZero($position['paid']))<x-bill-line :label="__('cng.paid_after_sale')" :value="$position['paid']" />@endunless
            @unless (Money::isZero($position['waived']))<x-bill-line :label="__('enums.adjustment_type.waiver')" :value="$position['waived']" />@endunless
        @endif
        <x-bill-line :label="__('people.baki')" :value="$position['due']" strong />
    </dl>
    @if ($position['schedule'] !== [])
        <section>
            <h2 class="mb-1 font-semibold">{{ __('cng.schedule') }}</h2>
            <ol class="gap-x-8 sm:columns-2 print:columns-2">
                @foreach ($position['schedule'] as $row)
                    <li data-kisti class="flex break-inside-avoid justify-between gap-3 border-b border-line py-1 tabular-nums"><span>{{ $row['number'] }}. {{ Carbon\CarbonImmutable::parse($row['due_date'])->format('d/m/Y') }}</span><span>{{ Money::format($row['amount']) }}</span></li>
                @endforeach
            </ol>
        </section>
    @endif
    @if ($contract->note)<p class="break-words">{{ __('money.note') }}: {{ $contract->note }}</p>@endif
    <div class="mt-12 grid grid-cols-2 gap-12 text-center">
        <p class="border-t border-ink pt-1">{{ __('cng.customer_signature') }}</p>
        <p class="border-t border-ink pt-1">{{ __('cng.made_by', ['name' => $contract->creator->name]) }}</p>
    </div>
</x-layouts.print>
