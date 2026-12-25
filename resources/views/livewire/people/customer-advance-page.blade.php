<div>
    <x-form-page :back="route('people.customers.show', $customer)" :button="__('people.review_advance')" class="max-w-2xl!">
        <div class="flex flex-wrap items-center justify-between gap-4 border-b border-line pb-4">
            <p class="min-w-0 break-words"><span class="text-xl font-semibold">{{ $customer->name }}</span><span class="block text-mute">{{ $customer->phone }}</span></p>
            <p class="text-right text-sm text-mute">{{ __('people.advance_held') }}<span class="block text-xl font-bold whitespace-nowrap text-ink tabular-nums">{{ App\Support\Money::format($held) }}</span></p>
        </div>
        <x-customer-advance-fields :$form :$accounts :$type />
    </x-form-page>
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
