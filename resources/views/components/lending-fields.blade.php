{{-- The boxes of money lent, after the borrower. Pair with the App\Livewire\Concerns\HasLendingForm trait. --}}
@props(['form', 'accounts', 'percentIs' => null])
@use('App\Enums\LendingInterest')
@php($isRunning = ($form['already_running'] ?? '0') === '1')
@php($interest = LendingInterest::tryFrom($form['interest_type'] ?? ''))
<div class="flex flex-col gap-1">
    <x-field name="form.already_running" :label="__('loans.when_lent')" :options="['0' => __('loans.going_out_now'), '1' => __('loans.already_running')]" wire:model.live="form.already_running" />
    @if ($isRunning)<p class="text-sm text-mute">{{ __('loans.already_running_hint') }}</p>@endif
</div>
<x-money-field name="form.amount" :label="$isRunning ? __('loans.still_out') : __('money.amount')" lead wire:model.live.debounce.500ms="form.amount" />
@unless ($isRunning)
    <x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.from_which_account')" way="out" amounts="form.amount" />
@endunless
<div class="grid items-start gap-4 sm:grid-cols-2">
    <x-field name="form.date" type="date" :label="$isRunning ? __('loans.date_running') : __('money.date')" max="{{ today()->toDateString() }}" />
    <x-field name="form.return_date" type="date" :label="__('loans.return_date')" />
    <x-field name="form.interest_type" :label="__('loans.interest_kind')" :options="collect(LendingInterest::cases())->mapWithKeys(fn ($kind) => [$kind->value => $kind->label()])->all()" wire:model.live="form.interest_type" />
    @if ($interest === LendingInterest::Fixed)
        <x-money-field name="form.interest_value" :label="__('loans.interest_taka')" />
    @elseif ($interest === LendingInterest::Percent)
        <x-field name="form.interest_value" inputmode="decimal" autocomplete="off" :label="__('loans.interest_percent')" :hint="$percentIs === null ? null : __('loans.interest_is', ['amount' => App\Support\Money::format($percentIs)])" wire:model.live.debounce.500ms="form.interest_value" />
    @endif
</div>
<x-field name="form.description" :label="__('loans.for_what')" maxlength="200" />
<x-field name="form.note" :label="__('money.note')" maxlength="300" />
