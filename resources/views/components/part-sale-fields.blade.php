{{-- The boxes of a parts bill. Pair with the App\Livewire\Concerns\HasPartSaleForm trait. --}}
@props(['form', 'picked', 'found', 'search', 'customer', 'customers', 'discountTypes', 'bill', 'baki', 'accounts', 'canAddCustomer' => true])
@php($items = array_values(array_filter((array) ($form['items'] ?? []), 'is_array')))
@foreach ($items as $index => $item)
    @php($part = $picked[(int) (is_string($item['part_id'] ?? null) ? $item['part_id'] : 0)] ?? null)
    <fieldset wire:key="item-{{ $part?->id }}-{{ $index }}" class="flex flex-col gap-3 rounded-xl border border-line p-4">
        <legend class="px-2 font-semibold break-words">{{ $part?->fullName() ?? __('parts.choose_part') }}</legend>
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
            <x-field :name="'form.items.'.$index.'.qty'" :label="__('parts.quantity').($part ? ' ('.$part->unit->name.')' : '')" :hint="$part ? __('parts.in_stock').': '.App\Support\Quantity::format($part->qty_on_hand) : null" inputmode="decimal" autocomplete="off" class="text-xl font-semibold tabular-nums" wire:model.live.debounce.500ms="form.items.{{ $index }}.qty" />
            <x-money-field :name="'form.items.'.$index.'.unit_price'" :label="__('parts.unit_price')" wire:model.live.debounce.500ms="form.items.{{ $index }}.unit_price" />
            <x-field :name="'form.items.'.$index.'.discount_type'" :label="__('cng.discount')" :options="$discountTypes" wire:model.live="form.items.{{ $index }}.discount_type" />
            @if (($item['discount_type'] ?? '') !== '')
                <x-field :name="'form.items.'.$index.'.discount_value'" :label="$item['discount_type'] === 'percent' ? __('cng.discount_percent') : __('cng.discount_taka')" inputmode="decimal" autocomplete="off" class="text-xl font-semibold tabular-nums" wire:model.live.debounce.500ms="form.items.{{ $index }}.discount_value" />
            @endif
        </div>
        <div class="flex items-center justify-between gap-4">
            <button type="button" wire:click="removeItem({{ $index }})" class="min-h-11 font-medium text-act-pay underline">{{ __('parts.remove_item') }}</button>
            @isset($bill['items'][$index])<p class="text-lg font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format(App\Support\Money::add($bill['items'][$index]['line_total'], $bill['items'][$index]['bill_discount_share'])) }}</p>@endisset
        </div>
        @error('form.items.'.$index.'.part_id') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
    </fieldset>
@endforeach
<x-part-picker :$found :$search price />
<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="form.discount_type" :label="__('parts.bill_discount')" :options="$discountTypes" wire:model.live="form.discount_type" />
    @if (($form['discount_type'] ?? '') !== '')
        <x-field name="form.discount_value" :label="$form['discount_type'] === 'percent' ? __('cng.discount_percent') : __('cng.discount_taka')" inputmode="decimal" autocomplete="off" class="text-xl font-semibold tabular-nums" wire:model.live.debounce.500ms="form.discount_value" />
    @endif
</div>
<div class="grid gap-4 sm:grid-cols-2">
    <div class="flex flex-col gap-2">
        <x-money-field name="form.paid_now" :label="__('parts.received_now')" :hint="__('parts.received_now_hint')" wire:model.live.debounce.500ms="form.paid_now" />
        <div><x-button variant="plain" wire:click="payAll">{{ __('parts.pay_all') }}</x-button></div>
    </div>
    <x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.to_which_account')" />
</div>
<x-customer-picker :$form :$customer :$customers :$canAddCustomer :hint="__('parts.walk_in_hint')" />
<div class="grid gap-4 sm:grid-cols-2">
    @can('owner')<x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />@else @error('form.date') <p role="alert" class="font-medium text-act-pay">{{ $message }}</p> @enderror @endcan
    <x-field name="form.note" :label="__('money.note')" maxlength="300" />
</div>
<dl class="grid grid-cols-2 gap-4 rounded-xl bg-brand-dark p-4 text-white sm:grid-cols-4">
    @unless (App\Support\Money::isZero($bill['discount_amount'] ?? '0'))
        <x-amount :label="__('parts.subtotal')" :value="$bill['subtotal']" />
        <x-amount :label="__('parts.bill_discount')" :value="$bill['discount_amount']" />
    @endunless
    <x-amount :label="__('parts.total')" :value="$bill['total']" class="text-xl" />
    @if ($baki !== null && ! str_starts_with($baki, '-'))<x-amount :label="__('parts.baki')" :value="$baki" class="text-xl" />@endif
</dl>
