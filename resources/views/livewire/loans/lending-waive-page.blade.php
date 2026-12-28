@use('App\Support\Money')
<div>
    <x-form-page :$back :button="__('money.check_entry')">
        <x-item-error />
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-1 rounded-lg bg-page px-4 py-3">
            <p class="min-w-0 break-words"><span class="font-semibold">{{ $lending->borrower->name }}</span><span class="block text-sm text-mute">{{ collect([$lending->description, $lending->date->format('d/m/Y')])->filter()->join(', ') }}</span></p>
            <p class="text-sm text-mute">{{ __('loans.still_out') }}<span class="block text-lg font-semibold text-ink tabular-nums">{{ Money::format($sum['left']) }}</span></p>
        </div>
        <x-lending-waive-fields />
    </x-form-page>
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
