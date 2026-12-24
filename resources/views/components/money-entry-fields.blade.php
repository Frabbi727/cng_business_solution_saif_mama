{{-- The fields of one money entry, for adding and for correcting. --}}
@props(['transfer' => false, 'accounts'])
<x-money-field name="form.amount" :label="__('money.amount')" />
<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="form.money_account_id" :label="$transfer ? __('money.from_account') : __('money.account')" :options="$accounts" />
    @if ($transfer)
        <x-field name="form.to_money_account_id" :label="__('money.to_account')" :options="['' => __('settings.choose')] + $accounts" />
        <x-money-field name="form.fee" :label="__('money.fee')" :hint="__('money.fee_hint')" />
    @endif
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
</div>
<x-field name="form.note" :label="__('money.note')" maxlength="300" />
