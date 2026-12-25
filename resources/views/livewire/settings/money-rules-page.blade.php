<div>
    <x-form-page class="max-w-2xl!">
        <x-field name="form.interest_rate" inputmode="decimal" :label="__('settings.interest_rate')" :hint="__('settings.interest_rate_hint')" />
        <x-field name="form.interest_mode" :label="__('settings.interest_mode')" :options="$modes" />
        <x-toggle name="form.parts_credit_allowed" :label="__('settings.parts_credit')" :hint="__('settings.parts_credit_hint')" />
        <x-toggle name="form.sells_spare_parts" :label="__('settings.spare_parts')" :hint="__('settings.spare_parts_hint')" />
        @error('form.sells_spare_parts') <p role="alert" class="font-medium text-act-pay">{{ $message }}</p> @enderror
    </x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
