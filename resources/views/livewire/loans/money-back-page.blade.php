<div>
    <x-form-page :back="route('loans.lent')" :button="__('money.check_entry')">
        <x-money-back-fields :$form :$lendings :$accounts :$sum />
    </x-form-page>
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
