{{-- Everything about the CNG that is being sold, read from top to bottom: what it is, who it came from, what it cost and what this sale leaves. Costs are null for a salesman. --}}
@props(['unit', 'costs', 'terms', 'total', 'kisti', 'isKisti', 'isAvailable'])
@use('App\Support\Money')
@php
    $purchase = $unit?->purchase;
    $isLoss = $costs !== null && $costs['profit'] !== null && str_starts_with($costs['profit'], '-');
    $hasDue = $terms['principal'] !== null && Money::compare($terms['principal'], '0') > 0;
    $isPaidTooMuch = $terms['principal'] !== null && str_starts_with($terms['principal'], '-');
@endphp
<section {{ $attributes->class('scroll-mt-18 overflow-hidden rounded-lg border border-line bg-white xl:sticky xl:top-18 xl:max-h-[calc(100dvh-5.5rem)] xl:overflow-y-auto') }} aria-label="{{ __('cng.the_cng') }}">
    @if ($unit === null)
        <x-empty icon="cng" class="xl:py-24">
            {{ Gate::allows('owner') ? __('cng.choose_to_see') : __('cng.choose_to_see_sale') }}
            <x-slot:action>@can('owner')<x-button variant="plain" :href="route('cng.buy')"><x-icon name="plus" />{{ __('cng.buy_new') }}</x-button>@endcan</x-slot:action>
        </x-empty>
    @else
        <div class="p-4 sm:px-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-xl font-semibold break-words">{{ $unit->name() }}</h2>
                <x-badge :tone="$unit->status->tone()">{{ $unit->status->label() }}</x-badge>
            </div>
            <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-2">
                <div class="min-w-0"><dt class="text-sm text-mute">{{ __('cng.chassis_no') }}</dt><dd class="font-medium break-all">{{ $unit->chassis_no }}</dd></div>
                <div class="min-w-0"><dt class="text-sm text-mute">{{ __('cng.engine_no') }}</dt><dd class="font-medium break-all">{{ $unit->engine_no }}</dd></div>
            </dl>
        </div>
        @if ($costs)
            <dl class="grid grid-cols-2 gap-4 bg-brand-pale px-4 py-3 sm:px-5 xl:sticky xl:top-0">
                <div><dt class="text-sm">{{ __('cng.total_actual_cost') }}</dt><dd class="text-2xl font-bold whitespace-nowrap tabular-nums">{{ Money::format($unit->total_cost) }}</dd></div>
                <div aria-live="polite">
                    <dt class="text-sm">{{ $isLoss ? __('cng.loss') : __('cng.profit') }}</dt>
                    @if ($costs['profit'] !== null)
                        <dd @class(['text-2xl font-bold whitespace-nowrap tabular-nums', $isLoss ? 'text-act-pay' : 'text-brand-dark'])>{{ Money::format(ltrim($costs['profit'], '-')) }}</dd>
                    @else
                        <dd class="pt-1 text-mute">{{ $isAvailable ? __('cng.type_price_for_profit') : __('cng.already_sold') }}</dd>
                    @endif
                </div>
            </dl>
            <div class="divide-y divide-line px-4 sm:px-5">
                @if ($purchase)
                    <div class="py-4">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                            <h3 class="font-semibold"><span class="sr-only">{{ __('people.supplier') }}: </span>{{ $purchase->supplier->name }}</h3>
                            @if ($purchase->supplier->phone)<a href="tel:{{ $purchase->supplier->phone }}" class="text-brand-dark tabular-nums hover:underline">{{ $purchase->supplier->phone }}</a>@endif
                        </div>
                        <dl class="my-2 grid grid-cols-2 gap-x-4 gap-y-2 sm:grid-cols-3">
                            <div><dt class="text-sm text-mute">{{ __('cng.bought_on') }}</dt><dd class="tabular-nums">{{ $purchase->date->format('d/m/Y') }}</dd></div>
                            <div><dt class="text-sm text-mute">{{ __('cng.purchase_no') }}</dt><dd>{{ $purchase->purchase_no }}</dd></div>
                            @if ($purchase->invoice_no)<div class="min-w-0"><dt class="text-sm text-mute">{{ __('cng.invoice_no') }}</dt><dd class="break-words">{{ $purchase->invoice_no }}</dd></div>@endif
                        </dl>
                        <dl>
                            @if (Money::compare($purchase->goods_total, $unit->purchase_price) !== 0)
                                <x-sheet-line :label="__('cng.whole_purchase', ['count' => $purchase->units->where('status', '!=', App\Enums\UnitStatus::Cancelled)->count()])" :value="$purchase->goods_total" />
                            @endif
                            @if ($costs['before'] !== []) <x-sheet-line :label="__('cng.price')" :value="$unit->purchase_price" /> @endif
                            <x-sheet-line :label="__('cng.paid_when_buying')" :value="$costs['paid']" />
                            @if (str_starts_with($costs['supplier_balance'], '-'))
                                <x-sheet-line :label="__('cng.advance_with_supplier')" :value="ltrim($costs['supplier_balance'], '-')">{{ __('cng.all_purchases') }}</x-sheet-line>
                            @else
                                <x-sheet-line :label="__('cng.owed_to_supplier')" :value="$costs['supplier_balance']" :tone="Money::isZero($costs['supplier_balance']) ? '' : 'bad'">{{ __('cng.all_purchases') }}</x-sheet-line>
                            @endif
                        </dl>
                    </div>
                @endif
                <div class="py-4">
                    <div class="flex items-center justify-between gap-4">
                        <h3 class="font-semibold">{{ __('cng.cost_of_this') }}</h3>
                        @if ($isAvailable)<a href="{{ route('cng.stock.cost', $unit) }}" target="_blank" class="font-medium text-brand-dark hover:underline">{{ __('cng.add_cost') }}<span class="sr-only"> ({{ __('cng.opens_new_tab') }})</span></a>@endif
                    </div>
                    <dl class="mt-1">
                        <x-sheet-line :label="$costs['start']['label']" :value="$costs['start']['total']">{{ $costs['start']['lines'][0]['date']?->format('d/m/Y') }}</x-sheet-line>
                        @foreach ($costs['extras'] as $group)
                            @php($lines = array_filter($group['lines'], fn (array $line): bool => ! $line['deleted']))
                            <x-sheet-line wire:key="cost-{{ $loop->index }}" :label="$group['label']" :value="$group['total']" sign="+">
                                @foreach ($lines as $line)
                                    <span class="block">{{ $line['label'] === $group['label'] ? '' : $line['label'].', ' }}{{ $line['date']?->format('d/m/Y') }}{{ count($lines) > 1 ? ': '.Money::format($line['amount']) : '' }}</span>
                                @endforeach
                            </x-sheet-line>
                        @endforeach
                        @if (count($costs['extras']) > 1)<x-sheet-line :label="__('cng.extra_costs')" :value="$costs['extra_total']" class="text-mute" />@endif
                        <x-sheet-line :label="__('cng.total_actual_cost')" :value="$unit->total_cost" sign="=" strong />
                    </dl>
                    @if ($isAvailable && $costs['extras'] === [])<p class="mt-2 rounded-md bg-sun px-3 py-2 text-sm text-sun-ink">{{ __('cng.no_extra_costs') }}</p>@endif
                    @if ($costs['before'] !== [])
                        <details class="mt-2">
                            <summary class="py-1 text-sm font-medium text-mute">{{ __('cng.before_return') }}</summary>
                            <dl class="text-sm text-mute">
                                @foreach ($costs['before'] as $group)<x-sheet-line :label="$group['label']" :value="$group['total']" />@endforeach
                            </dl>
                        </details>
                    @endif
                </div>
            </div>
        @endif
        @if ($isAvailable && $terms['sale_price'] !== null && $terms['discount_amount'] !== null)
            <div class="border-t border-line px-4 py-4 sm:px-5">
                <h3 class="font-semibold">{{ __('cng.this_sale') }}</h3>
                <dl class="mt-1">
                    <x-sheet-line :label="__('cng.sale_price')" :value="$terms['sale_price']" />
                    @unless (Money::isZero($terms['discount_amount']))<x-sheet-line :label="__('cng.discount')" :value="$terms['discount_amount']" sign="−" />@endunless
                    @if ($costs)
                        <x-sheet-line :label="__('cng.total_actual_cost')" :value="$unit->total_cost" sign="−" />
                        <x-sheet-line :label="$isLoss ? __('cng.loss') : __('cng.profit')" :value="ltrim($costs['profit'], '-')" :tone="$isLoss ? 'bad' : 'good'" sign="=" strong>{{ $hasDue ? __('cng.no_interest_in_profit') : '' }}</x-sheet-line>
                    @endif
                </dl>
                @if ($terms['down_payment'] !== null && ! $isPaidTooMuch)
                    <dl class="mt-3 border-t border-line pt-2">
                        <x-sheet-line :label="__('cng.down_payment')" :value="$terms['down_payment']" :tone="Money::isZero($terms['down_payment']) ? '' : 'good'" />
                        @if ($hasDue && $total !== null)
                            <x-sheet-line :label="__('cng.principal')" :value="$terms['principal']" />
                            <x-sheet-line :label="__('cng.interest')" :value="$terms['interest_total']" sign="+" />
                        @endif
                        <x-sheet-line :label="__('cng.due_after_sale')" :value="$hasDue ? $total ?? $terms['principal'] : '0.00'" :tone="$hasDue ? 'bad' : ''" strong>{{ $isKisti && $kisti !== null ? __('cng.kisti_plan', ['amount' => Money::format($kisti), 'months' => $terms['tenure_months']]) : '' }}</x-sheet-line>
                    </dl>
                @endif
            </div>
        @endif
    @endif
</section>
