<div>
    <x-form-page :$back :another="$partId === null ? __('common.save_add_another') : null"><x-part-fields :$choices /></x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
