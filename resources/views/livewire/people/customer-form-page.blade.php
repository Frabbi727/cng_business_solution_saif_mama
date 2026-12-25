<div>
    <x-form-page :$back><x-customer-fields /></x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
