<div>
    <x-form-page :back="route('parts.count')"><x-adjustment-fields :$form :$part :$found :search="$partSearch" :$kinds /></x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
