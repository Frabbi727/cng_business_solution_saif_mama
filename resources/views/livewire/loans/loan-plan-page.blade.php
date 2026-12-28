<div>
    <x-form-page :$back :button="__('money.check_entry')">
        <x-item-error />
        <p class="text-mute">{{ __('loans.new_plan_hint') }}</p>
        <x-loan-plan-fields :$every>
            <x-field name="form.interest_rate" inputmode="decimal" autocomplete="off" :label="__('loans.rate')" />
        </x-loan-plan-fields>
    </x-form-page>
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
