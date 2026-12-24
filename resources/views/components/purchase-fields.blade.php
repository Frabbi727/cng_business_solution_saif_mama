{{-- The boxes of a CNG purchase. Pair with the App\Livewire\Concerns\HasPurchaseForm trait. --}}
@props(['form', 'suppliers', 'brands', 'models', 'colors', 'accounts', 'totals'])
@php($units = array_values(array_filter((array) ($form['units'] ?? []), 'is_array')))
<div class="grid gap-4 sm:grid-cols-3">
    <x-field name="form.supplier_id" :label="__('people.supplier')" :options="$suppliers" />
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
    <x-field name="form.invoice_no" :label="__('cng.invoice_no')" maxlength="60" autocomplete="off" />
</div>
@foreach ($units as $index => $unit)
    <fieldset wire:key="unit-{{ $index }}-{{ count($units) }}" class="flex flex-col gap-4 rounded-xl border border-line p-4">
        <legend class="px-2 font-semibold">{{ __('cng.cng_number', ['number' => $index + 1]) }}</legend>
        <div class="grid gap-4 sm:grid-cols-3">
            <x-field :name="'form.units.'.$index.'.brand_id'" :label="__('cng.brand')" :options="$brands" wire:model.live="form.units.{{ $index }}.brand_id" />
            <x-field :name="'form.units.'.$index.'.model_id'" :label="__('cng.model')" :options="$models[(int) (is_string($unit['brand_id'] ?? null) ? $unit['brand_id'] : 0)] ?? ['' => __('common.choose')]" />
            <x-field :name="'form.units.'.$index.'.color_id'" :label="__('cng.color')" :options="$colors" />
            <x-field :name="'form.units.'.$index.'.chassis_no'" :label="__('cng.chassis_no')" maxlength="60" autocomplete="off" autocapitalize="characters" />
            <x-field :name="'form.units.'.$index.'.engine_no'" :label="__('cng.engine_no')" maxlength="60" autocomplete="off" autocapitalize="characters" />
            <x-money-field :name="'form.units.'.$index.'.price'" :label="__('cng.price')" wire:model.live.debounce.500ms="form.units.{{ $index }}.price" />
            @if (count($units) > 1)
                <x-field :name="'form.units.'.$index.'.extra_share'" :label="__('cng.extra_share')" :hint="__('cng.extra_share_hint')" inputmode="decimal" autocomplete="off" placeholder="৳" />
            @endif
        </div>
        @if (count($units) > 1)
            <button type="button" wire:click="removeUnit({{ $index }})" class="min-h-11 self-start font-medium text-act-pay underline">{{ __('cng.remove_unit') }}</button>
        @endif
    </fieldset>
@endforeach
@error('form.units') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
<div><x-button variant="plain" wire:click="addUnit">{{ __('cng.add_unit') }}</x-button></div>
<div class="grid gap-4 sm:grid-cols-2">
    <div class="flex flex-col gap-3 rounded-xl border border-line p-4">
        <x-money-field name="form.paid_now" :label="__('cng.paid_now')" :hint="__('cng.paid_now_hint')" wire:model.live.debounce.500ms="form.paid_now" />
        <x-payment-lines field="paid_lines" :lines="$form['paid_lines'] ?? []" :$accounts :label="__('money.from_account')" />
    </div>
    <div class="flex flex-col gap-3 rounded-xl border border-line p-4">
        <x-money-field name="form.extra_cost" :label="__('cng.extra_cost')" :hint="__('cng.extra_cost_hint')" />
        <x-payment-lines field="extra_lines" :lines="$form['extra_lines'] ?? []" :$accounts :label="__('money.from_account')" />
    </div>
</div>
<x-field name="form.note" :label="__('money.note')" maxlength="300" />
<dl class="grid grid-cols-2 gap-4 rounded-xl bg-brand-dark p-4 text-white">
    <div><dt>{{ __('cng.goods_total') }}</dt><dd class="text-2xl font-bold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($totals['goods']) }}</dd></div>
    <div><dt>{{ str_starts_with($totals['dena'], '-') ? __('people.advance') : __('people.dena') }}</dt><dd class="text-2xl font-bold whitespace-nowrap tabular-nums">{{ App\Support\Money::format(ltrim($totals['dena'], '-')) }}</dd></div>
</dl>
