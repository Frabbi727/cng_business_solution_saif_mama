<div>
    <x-item-error class="mb-4 max-w-3xl" />
    <x-card class="max-w-3xl">
        <form wire:submit="save" class="flex flex-col gap-4">
            <x-supplier-return-fields :$form :$suppliers :$balance :$picked :$found :search="$partSearch" :$value :$accounts />
            <div class="flex gap-3">
                <x-button type="submit">{{ __('parts.review_return') }}</x-button>
                <x-button variant="plain" :href="route('parts.supplier-returns')">{{ __('common.cancel') }}</x-button>
            </div>
        </form>
    </x-card>
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
