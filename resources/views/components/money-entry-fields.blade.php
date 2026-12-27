{{-- The fields of one money entry, for adding and for correcting. With comesIn the account says which way the money goes, and with from that account is not offered as the other one. --}}
@props(['transfer' => false, 'accounts', 'comesIn' => null, 'from' => null])
<x-money-field name="form.amount" :label="__('money.amount')" lead />
@if ($transfer)
    <div class="grid items-start gap-3 sm:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]">
        <x-field name="form.money_account_id" :label="__('money.from_account')" :options="$accounts" wire:model.live="form.money_account_id" />
        <span aria-hidden="true" class="grid place-items-center text-brand sm:mt-6 sm:h-control"><x-icon name="arrow" class="max-sm:rotate-90" /></span>
        <x-field name="form.to_money_account_id" :label="__('money.to_account')" :options="['' => __('settings.choose')] + Illuminate\Support\Arr::except($accounts, [$from])" />
    </div>
@endif
<div class="grid gap-4 sm:grid-cols-2">
    @if ($transfer)
        <x-money-field name="form.fee" :label="__('money.fee')" :hint="__('money.fee_hint')" />
    @else
        <x-field name="form.money_account_id" :label="match ($comesIn) { true => __('money.to_which_account'), false => __('money.from_which_account'), null => __('money.account') }" :options="$accounts" />
    @endif
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
</div>
@if ($transfer)
    <x-balance-after :parts="[
        ['out' => true, 'account' => 'form.money_account_id', 'amounts' => ['form.amount', 'form.fee']],
        ['out' => false, 'account' => 'form.to_money_account_id', 'amounts' => ['form.amount']],
    ]" />
@elseif ($comesIn !== null)
    <x-balance-after :parts="[['out' => ! $comesIn, 'account' => 'form.money_account_id', 'amounts' => ['form.amount']]]" />
@endif
<x-field name="form.note" :label="__('money.note')" maxlength="300" />
