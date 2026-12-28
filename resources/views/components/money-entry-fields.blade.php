{{-- The fields of one money entry, for adding and for correcting. With comesIn the account says which way the money goes, and with from that account is not offered as the other one. --}}
@props(['transfer' => false, 'accounts', 'comesIn' => null, 'from' => null])
<x-money-field name="form.amount" :label="__('money.amount')" lead />
@if ($transfer)
    <div class="grid gap-4">
        <x-field name="form.money_account_id" :label="__('money.from_account')" :options="$accounts" wire:model.live="form.money_account_id" />
        <div class="relative">
            <span aria-hidden="true" class="absolute -top-2.5 left-1/2 grid size-7 -translate-x-1/2 place-items-center rounded-full bg-brand-pale text-brand"><x-icon name="arrow" class="size-4 rotate-90" /></span>
            <x-field name="form.to_money_account_id" :label="__('money.to_account')" :options="['' => __('settings.choose')] + Illuminate\Support\Arr::except($accounts, [$from])" />
        </div>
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
