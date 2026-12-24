<div>
    <x-item-error class="mb-4 max-w-4xl" />
    <x-card class="max-w-4xl">
        <form wire:submit="save" class="flex flex-col gap-4">
            <x-purchase-fields :$form :$suppliers :$brands :$models :$colors :$accounts :$totals />
            <div><x-button type="submit">{{ __('common.save') }}</x-button></div>
        </form>
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
