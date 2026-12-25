<div>
    <x-form-page :back="route('parts.supplier-returns')" :button="__('parts.review_return')">
        <x-supplier-return-fields :$form :$suppliers :$balance :$picked :$found :search="$partSearch" :$value :$accounts />
    </x-form-page>
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
