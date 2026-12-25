@props(['form', 'accounts'])
@use('App\Enums\UnitCostType')
@php($isOther = ($form['type'] ?? null) === UnitCostType::Other->value)
<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="form.type" :label="__('cng.cost_type')" :options="collect(UnitCostType::cases())->mapWithKeys(fn (UnitCostType $type): array => [$type->value => $type->label()])->all()" wire:model.live="form.type" />
    <x-field name="form.name" :label="__('cng.cost_name')" :hint="__($isOther ? 'cng.cost_name_hint' : 'cng.cost_name_optional')" maxlength="80" />
    <x-money-field name="form.amount" :label="__('money.amount')" />
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
</div>
<x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.from_account')" class="max-w-xl" />
<x-field name="form.note" :label="__('money.note')" maxlength="300" />
