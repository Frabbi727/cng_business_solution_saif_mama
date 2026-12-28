<div>
    <x-form-page :$back>
        <div class="grid items-start gap-4 sm:grid-cols-2">
            <x-field name="form.name" :label="__('loans.loan_name')" maxlength="80" autocomplete="off" />
            <x-field name="form.lender" :label="__('loans.lender')" maxlength="80" autocomplete="off" />
            <x-field name="form.kind" :label="__('loans.kind')" :options="App\Enums\LoanKind::options()" wire:model.live="form.kind" />
            <x-field name="form.date" type="date" :label="__('loans.began_on')" max="{{ today()->toDateString() }}" />
        </div>
        <x-loan-fields :$form />
    </x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
