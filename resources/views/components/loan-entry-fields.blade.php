{{-- The boxes of something that happens on a loan. Pair with the App\Livewire\Concerns\HasLoanEntryForm trait. --}}
@props(['form', 'type', 'accounts', 'interestIsIn' => false])
@use('App\Enums\LoanEntryType')
<x-money-field name="form.amount" :label="__('money.amount')" lead wire:model.live.debounce.500ms="form.amount" />
@if ($type === LoanEntryType::Repaid)
    <fieldset class="flex flex-col gap-2 rounded-lg bg-page p-4">
        <legend class="float-left mb-1 w-full text-sm font-medium">{{ __('loans.loan_split') }}</legend>
        <div class="grid items-start gap-4 sm:grid-cols-2">
            <x-money-field name="form.principal" :label="__('loans.loan_principal')" wire:model.live.debounce.500ms="form.principal" />
            <x-money-field name="form.interest" :label="__('loans.interest')" wire:model.live.debounce.500ms="form.interest" />
        </div>
        <p class="text-sm text-mute">{{ __($interestIsIn ? 'loans.interest_is_in' : 'loans.loan_split_hint') }}</p>
    </fieldset>
@elseif ($type === LoanEntryType::Interest)
    <p class="text-sm text-mute">{{ __('loans.added_interest_hint') }}</p>
@elseif ($type === LoanEntryType::Waived)
    <p class="text-sm text-mute">{{ __('loans.loan_waived_hint') }}</p>
@endif
@if ($type->movesMoney())
    <x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__($type === LoanEntryType::Repaid ? 'money.from_which_account' : 'money.to_which_account')" :way="$type === LoanEntryType::Repaid ? 'out' : 'in'" amounts="form.amount" />
@endif
<div class="grid items-start gap-4 sm:grid-cols-2">
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" wire:model.live="form.date" />
    <x-field name="form.note" :label="__('money.note')" maxlength="300" />
</div>
