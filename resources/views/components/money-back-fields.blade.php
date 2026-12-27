{{-- The boxes of lent money that came back. Pair with the App\Livewire\Concerns\HasMoneyBackForm trait. --}}
@props(['form', 'lendings', 'accounts', 'sum' => null])
@use('App\Support\Money')
<div class="flex flex-col gap-1">
    <x-field name="form.lending_id" :label="__('loans.which_lending')" :options="$lendings" wire:model.live="form.lending_id" />
    @if ($sum)<p class="text-sm text-mute tabular-nums">{{ __('loans.has_out', ['amount' => Money::format($sum['left'])]) }}@unless (Money::isZero($sum['interest_left'])){{ __('loans.and_interest', ['amount' => Money::format($sum['interest_left'])]) }}@endunless</p>@endif
</div>
<x-money-field name="form.amount" :label="__('money.amount')" lead wire:model.live.debounce.500ms="form.amount" />
<fieldset class="flex flex-col gap-2 rounded-lg bg-page p-4">
    <legend class="float-left mb-1 w-full text-sm font-medium">{{ __('loans.split') }}</legend>
    <div class="grid items-start gap-4 sm:grid-cols-2">
        <x-money-field name="form.principal" :label="__('loans.principal')" wire:model.live.debounce.500ms="form.principal" />
        <x-money-field name="form.interest" :label="__('loans.interest')" wire:model.live.debounce.500ms="form.interest" />
    </div>
    <p class="text-sm text-mute">{{ __('loans.split_hint') }}</p>
</fieldset>
<x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.to_which_account')" way="in" amounts="form.amount" />
<div class="grid items-start gap-4 sm:grid-cols-2">
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
    <x-field name="form.note" :label="__('money.note')" maxlength="300" />
</div>
