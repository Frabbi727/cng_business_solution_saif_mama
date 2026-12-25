<div>
    <x-item-error class="mb-4 max-w-2xl" />
    <x-card class="max-w-2xl">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-4 border-b border-line pb-4">
            <p class="min-w-0 break-words"><span class="text-xl font-semibold">{{ $customer->name }}</span><span class="block text-mute">{{ $customer->phone }}</span></p>
            <p class="text-right text-sm text-mute">{{ __('people.advance_held') }}<span class="block text-xl font-bold whitespace-nowrap text-ink tabular-nums">{{ App\Support\Money::format($held) }}</span></p>
        </div>
        <form wire:submit="save" class="flex flex-col gap-4">
            <x-customer-advance-fields :$form :$accounts :$type />
            <div class="flex gap-3">
                <x-button type="submit">{{ __('people.review_advance') }}</x-button>
                <x-button variant="plain" :href="route('people.customers.show', $customer)">{{ __('common.cancel') }}</x-button>
            </div>
        </form>
    </x-card>
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
