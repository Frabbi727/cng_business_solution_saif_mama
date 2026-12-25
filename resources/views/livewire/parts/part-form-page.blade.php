<div>
    <x-form-page :$back :another="$partId === null ? __('common.save_add_another') : null"><x-part-fields :$choices :code="$partId !== null" /></x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
