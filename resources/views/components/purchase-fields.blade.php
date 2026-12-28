{{-- The boxes of a CNG purchase. Carrying and decoration are added on the page of the CNG, so only a purchase saved with them shows them. Pair with the App\Livewire\Concerns\HasPurchaseForm trait. --}}
@props(['form', 'suppliers', 'brands', 'models', 'colors', 'accounts', 'totals', 'hasCosts' => false])
@use('App\Support\Money')
@php($units = array_values(array_filter((array) ($form['units'] ?? []), 'is_array')))
<div class="grid gap-4 sm:grid-cols-3">
    <x-field name="form.supplier_id" :label="__('people.supplier')" :options="$suppliers" />
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
    <x-field name="form.invoice_no" :label="__('cng.invoice_no')" maxlength="60" autocomplete="off" />
</div>
@foreach ($units as $index => $unit)
    <fieldset wire:key="unit-{{ $index }}-{{ count($units) }}" class="flex flex-col gap-4 rounded-xl border border-line p-4">
        <legend class="float-left w-full font-semibold">{{ count($units) > 1 ? __('cng.cng_number', ['number' => $index + 1]) : __('cng.the_cng') }}</legend>
        <div class="grid gap-4 sm:grid-cols-3">
            <x-field :name="'form.units.'.$index.'.brand_id'" :label="__('cng.brand')" :options="$brands" wire:model.live="form.units.{{ $index }}.brand_id" />
            <x-field :name="'form.units.'.$index.'.model_id'" :label="__('cng.model')" :options="$models[(int) (is_string($unit['brand_id'] ?? null) ? $unit['brand_id'] : 0)] ?? ['' => __('common.choose')]" />
            <x-field :name="'form.units.'.$index.'.color_id'" :label="__('cng.color')" :options="$colors" />
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field :name="'form.units.'.$index.'.chassis_no'" :label="__('cng.chassis_no')" maxlength="60" autocomplete="off" autocapitalize="characters" />
            <x-field :name="'form.units.'.$index.'.engine_no'" :label="__('cng.engine_no')" maxlength="60" autocomplete="off" autocapitalize="characters" />
        </div>
        @if ($hasCosts)
            <h3 class="border-t border-line pt-4 font-semibold">{{ __('cng.what_it_costs') }}</h3>
            <div class="grid gap-4 sm:grid-cols-3">
                <x-money-field :name="'form.units.'.$index.'.price'" :label="__('cng.price')" wire:model.live.debounce.500ms="form.units.{{ $index }}.price" />
                <x-money-field :name="'form.units.'.$index.'.carrying'" :label="__('enums.cng_unit_cost_type.carrying')" :hint="__('cng.not_known_yet')" wire:model.live.debounce.500ms="form.units.{{ $index }}.carrying" />
                <x-money-field :name="'form.units.'.$index.'.decoration'" :label="__('enums.cng_unit_cost_type.decoration')" :hint="__('cng.not_known_yet')" wire:model.live.debounce.500ms="form.units.{{ $index }}.decoration" />
            </div>
            <p class="flex flex-wrap items-baseline justify-between gap-x-4 rounded-lg bg-brand-pale px-4 py-3 text-brand-dark" aria-live="polite">
                <span>{{ __('cng.actual_cost') }}</span>
                <span class="text-2xl font-bold whitespace-nowrap tabular-nums">{{ Money::format($totals['costs'][$index] ?? '0.00') }}</span>
            </p>
        @else
            <div class="grid gap-4 border-t border-line pt-4 sm:grid-cols-2">
                <x-money-field :name="'form.units.'.$index.'.price'" :label="__('cng.price')" :hint="__('cng.costs_come_later')" wire:model.live.debounce.500ms="form.units.{{ $index }}.price" />
            </div>
        @endif
        @if (count($units) > 1)
            <button type="button" wire:click="removeUnit({{ $index }})" class="min-h-control self-start font-medium text-act-pay underline">{{ __('cng.remove_unit') }}</button>
        @endif
    </fieldset>
@endforeach
@error('form.units') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
<fieldset class="flex flex-col gap-4 rounded-xl border border-line p-4">
    <legend class="float-left w-full font-semibold">{{ __('cng.payment') }}</legend>
    <div class="grid gap-4 sm:grid-cols-2">
        <x-money-field name="form.paid_now" :label="__('cng.paid_to_supplier')" :hint="__('cng.paid_now_hint')" wire:model.live.debounce.500ms="form.paid_now" />
        <x-payment-lines field="paid_lines" :lines="$form['paid_lines'] ?? []" :$accounts :label="__('money.from_account')" way="out" amounts="form.paid_now" />
    </div>
    @unless (Money::isZero($totals['extra']))
        <div wire:key="extra-lines" class="grid gap-4 border-t border-line pt-4 sm:grid-cols-2">
            <p><span class="block text-sm font-medium text-mute">{{ __('cng.carrying_and_decoration') }}</span><span class="text-lg font-semibold tabular-nums">{{ Money::format($totals['extra']) }}</span></p>
            <x-payment-lines field="extra_lines" :lines="$form['extra_lines'] ?? []" :$accounts :label="__('money.from_account')" />
        </div>
    @endunless
    <p class="flex flex-wrap items-baseline justify-between gap-x-4 border-t border-line pt-4" aria-live="polite">
        <span>{{ str_starts_with($totals['dena'], '-') ? __('people.advance') : __('cng.will_owe') }}</span>
        <span class="text-xl font-bold whitespace-nowrap tabular-nums">{{ Money::format(ltrim($totals['dena'], '-')) }}</span>
    </p>
</fieldset>
<x-field name="form.note" :label="__('money.note')" maxlength="300" />
