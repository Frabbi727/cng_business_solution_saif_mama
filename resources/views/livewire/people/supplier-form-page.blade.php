<div>
    <x-form-page :$back><x-supplier-fields /></x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
