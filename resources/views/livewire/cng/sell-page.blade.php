<div>
    <x-item-error class="mb-4 max-w-4xl" />
    <x-card class="max-w-4xl">
        <form wire:submit="save" class="flex flex-col gap-4">
            <x-sale-fields :$form :$unit :$units :$customer :$customers :$discountTypes :$terms :$total :$kisti :$isKisti :$accounts />
            <div><x-button type="submit">{{ __('cng.sell') }}</x-button></div>
        </form>
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
