{{-- The boxes of one change on a contract: payment, settle, waive, fee, dates or return. --}}
@props(['change', 'form', 'accounts'])
<div class="grid gap-4 sm:grid-cols-2">
    @if ($change === 'settle')
        <x-money-field name="form.received" :label="__('people.received_now')" :hint="__('cng.settle_hint')" wire:model.live.debounce.500ms="form.received" />
        <x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.to_which_account')" way="in" amounts="form.received" />
    @elseif ($change === 'payment')
        <x-money-field name="form.amount" :label="__('people.received_now')" />
        <x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.to_which_account')" notes way="in" amounts="form.amount" />
    @elseif ($change === 'waive')
        <x-money-field name="form.amount" :label="__('cng.maf_amount')" />
    @elseif ($change === 'fee')
        <x-money-field name="form.amount" :label="__('enums.adjustment_type.charge')" />
        <x-field name="form.due_date" type="date" :label="__('cng.fee_due')" />
    @elseif ($change === 'dates')
        <x-field name="form.months" :label="__('cng.months')" inputmode="numeric" autocomplete="off" maxlength="3" />
        <x-field name="form.first_due_date" type="date" :label="__('cng.first_kisti')" />
    @elseif ($change === 'return')
        <x-money-field name="form.agreed_value" :label="__('cng.agreed_value')" :hint="__('cng.agreed_value_hint')" wire:model.live.debounce.500ms="form.agreed_value" />
        <x-money-field name="form.refund" :label="__('cng.refund')" :hint="__('cng.refund_hint')" wire:model.live.debounce.500ms="form.refund" />
        <x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.from_account')" way="out" amounts="form.refund" />
    @endif
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
</div>
