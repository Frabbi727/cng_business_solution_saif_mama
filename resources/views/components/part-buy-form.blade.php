{{-- The product being bought: what is there now, and the boxes of this purchase. --}}
@props(['part', 'form', 'suppliers', 'accounts', 'totals', 'earlier', 'about'])
@php
    use App\Support\Money;
    use App\Support\Quantity;

    $unit = $part->unit->name;
    $cost = $part->averageCost();
    $profit = $cost === null ? null : Money::sub($part->sale_price, $cost);
    $isLoss = $profit !== null && str_starts_with($profit, '-');
    $last = $earlier->first();
@endphp
<x-buy-section tone="stock" icon="parts" :title="__('parts.stock_now')" wire:key="stock-{{ $part->id }}">
    <dl class="grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-3">
        <div>
            <dt class="text-sm text-mute">{{ __('parts.in_stock') }}</dt>
            <dd class="text-xl font-bold text-act-receive tabular-nums">{{ Quantity::isZero($part->qty_on_hand) ? __('parts.no_stock') : Quantity::format($part->qty_on_hand).' '.$unit }}</dd>
        </div>
        <div><dt class="text-sm text-mute">{{ __('parts.average_cost') }}</dt><dd class="text-xl font-bold tabular-nums">{{ $cost === null ? '—' : Money::format($cost) }}</dd></div>
        <div><dt class="text-sm text-mute">{{ __('parts.stock_value') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ Money::format($part->stock_value) }}</dd></div>
        <div><dt class="text-sm text-mute">{{ __('parts.sale_price') }}</dt><dd class="text-xl font-bold tabular-nums">{{ Money::format($part->sale_price) }}</dd></div>
        @if ($profit !== null)
            <div><dt class="text-sm text-mute">{{ __($isLoss ? 'parts.loss_each' : 'parts.profit_each') }}</dt><dd @class(['text-xl font-bold tabular-nums', 'text-act-pay' => $isLoss, 'text-brand-dark' => ! $isLoss])>{{ Money::format(ltrim($profit, '-')) }}</dd></div>
        @endif
    </dl>
    @if ($last === null)
        <p class="border-t border-line pt-3 text-mute">{{ __('parts.never_bought') }}</p>
    @else
        <div class="border-t border-line pt-3">
            <p class="text-sm text-mute">{{ __('parts.last_bought') }}</p>
            <x-earlier-purchase :item="$last" :$unit />
            @if ($earlier->count() > 1)
                <details wire:ignore.self class="mt-1">
                    <summary class="flex min-h-control w-fit items-center font-medium text-act-receive hover:underline">{{ __('parts.earlier_purchases') }} ({{ $earlier->count() - 1 }})</summary>
                    <ul class="divide-y divide-line">
                        @foreach ($earlier->skip(1) as $item)<li class="py-2"><x-earlier-purchase :$item :$unit /></li>@endforeach
                    </ul>
                </details>
            @endif
        </div>
    @endif
</x-buy-section>
<x-buy-section tone="buy" icon="cart" :title="__('parts.this_purchase')" wire:key="buy-{{ $part->id }}">
    <div class="grid grid-cols-2 gap-4">
        <x-field name="form.items.0.qty" :label="__('parts.quantity').' ('.$unit.')'" inputmode="decimal" autocomplete="off" class="text-xl font-semibold tabular-nums" wire:model.live.debounce.500ms="form.items.0.qty" />
        <x-money-field name="form.items.0.total" :label="__('parts.line_price')" class="text-xl" wire:model.live.debounce.500ms="form.items.0.total" />
    </div>
    @error('form.items.0.part_id') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
    <div aria-live="polite">
        @if ($about['each'])
            <p class="flex flex-wrap items-baseline gap-x-3 rounded-md bg-brand-pale px-3 py-2 tabular-nums">
                <span class="text-lg font-bold">{{ __('parts.each', ['amount' => Money::format($about['each'])]) }}</span>
                @if ($about['change'])<span @class(['font-semibold', 'text-act-pay' => $about['change']['isDearer'], 'text-brand-dark' => ! $about['change']['isDearer']])>{{ __($about['change']['isDearer'] ? 'parts.dearer' : 'parts.cheaper', ['amount' => Money::format($about['change']['amount']), 'percent' => $about['change']['percent']]) }}</span>@endif
            </p>
        @endif
    </div>
    <div class="grid gap-4 sm:grid-cols-3">
        <x-field name="form.supplier_id" :label="__('people.supplier')" :options="$suppliers" />
        <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" wire:model.live="form.date" />
        <x-field name="form.invoice_no" :label="__('cng.invoice_no')" maxlength="60" autocomplete="off" />
    </div>
    <x-purchase-money :$form :$accounts :$totals :extra-hint="__('parts.extra_cost_hint')" :note="false" />
</x-buy-section>
