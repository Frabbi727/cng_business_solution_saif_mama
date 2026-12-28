@php($isRunning = ($form['already_running'] ?? '0') === '1')
@php($isCc = ($form['kind'] ?? '') === App\Enums\LoanKind::Cc->value)
<div>
    <x-form-page :back="route('loans.taken')" :button="__('money.check_entry')">
        <div class="grid items-start gap-4 sm:grid-cols-2">
            <x-field name="form.name" :label="__('loans.loan_name')" :hint="__('loans.loan_name_hint')" maxlength="80" autocomplete="off" />
            <x-field name="form.lender" :label="__('loans.lender')" maxlength="80" autocomplete="off" />
            <x-field name="form.kind" :label="__('loans.kind')" :options="App\Enums\LoanKind::options()" wire:model.live="form.kind" />
            <x-field name="form.date" type="date" :label="__('loans.began_on')" max="{{ today()->toDateString() }}" />
        </div>
        <div class="flex flex-col gap-1">
            <x-field name="form.already_running" :label="__('loans.coming_or_running')" :options="['0' => __('loans.coming_now'), '1' => __('loans.loan_already_running')]" wire:model.live="form.already_running" />
            @if ($isRunning)<p class="text-sm text-mute">{{ __('loans.loan_running_hint') }}</p>@endif
        </div>
        <x-money-field name="form.amount" :label="__($isRunning ? 'loans.owed_now' : 'loans.received')" lead wire:model.live.debounce.500ms="form.amount" />
        @if ($isRunning)
            <x-field name="form.owed_on" type="date" :label="__('loans.owed_on')" max="{{ today()->toDateString() }}" />
        @else
            <x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.to_which_account')" way="in" amounts="form.amount" />
        @endif
        @unless ($isCc)
            <fieldset class="flex flex-col gap-3 rounded-lg bg-page p-4">
                <legend class="float-left mb-1 w-full font-medium">{{ __($isRunning ? 'loans.installments_left' : 'loans.installments') }}</legend>
                <p class="text-sm text-mute">{{ __('loans.plan_hint') }}</p>
                <x-loan-plan-fields :$every />
            </fieldset>
        @endunless
        <x-loan-fields :$form />
    </x-form-page>
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
