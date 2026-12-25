<div>
    <x-item-error class="mb-4 max-w-2xl" />
    <x-card class="max-w-2xl">
        <form wire:submit="save" class="flex flex-col gap-4">
            <x-field name="form.staff_id" :label="__('menu.expenses_staff')" :options="$staff" />
            <x-payment-out-fields :$form :$accounts />
            <div><x-button type="submit">{{ __('common.save') }}</x-button></div>
        </form>
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
