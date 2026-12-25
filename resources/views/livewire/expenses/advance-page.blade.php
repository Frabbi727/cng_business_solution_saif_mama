<div>
    <x-form-page class="max-w-2xl!">
        <x-field name="form.staff_id" :label="__('menu.expenses_staff')" :options="$staff" />
        <x-payment-out-fields :$form :$accounts />
    </x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
