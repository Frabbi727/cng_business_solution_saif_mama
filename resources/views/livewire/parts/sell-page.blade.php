<div>
    <x-item-error class="mb-4 max-w-4xl" />
    <x-card class="max-w-4xl">
        <form wire:submit="save" class="flex flex-col gap-4">
            <x-part-sale-fields :$form :$picked :$found :search="$partSearch" :$customer :$customers :$discountTypes :$bill :$baki :$accounts />
            <div><x-button type="submit">{{ __('parts.sell') }}</x-button></div>
        </form>
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
