@props(['form', 'accounts'])
<div class="grid gap-4 sm:grid-cols-3">
    <x-field name="form.name" :label="__('cng.cost_name')" :hint="__('cng.cost_name_hint')" maxlength="80" />
    <x-money-field name="form.amount" :label="__('money.amount')" />
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
</div>
<x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.from_account')" class="max-w-xl" />
<x-field name="form.note" :label="__('money.note')" maxlength="300" />
