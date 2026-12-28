@use('App\Support\Money')
<div>
    <x-form-page :$back :button="__('money.check_entry')">
        <x-item-error />
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-1 rounded-lg bg-page px-4 py-3">
            <p class="min-w-0 break-words"><span class="font-semibold">{{ $loan->name }}</span><span class="block text-sm text-mute">{{ $loan->lender }}</span></p>
            <p class="text-sm text-mute">{{ __('loans.owed_now') }}<span class="block text-lg font-semibold text-ink tabular-nums">{{ Money::format($details['owed']) }}</span></p>
            @if ($type === App\Enums\LoanEntryType::Repaid && $details['next'])
                <p class="w-full text-sm text-mute tabular-nums">{{ __('loans.next_payment') }}: {{ Carbon\CarbonImmutable::parse($details['next']['due_date'])->format('d/m/Y') }}, {{ Money::format($details['next']['left']) }}</p>
            @elseif ($type === App\Enums\LoanEntryType::Taken && $details['can_take'] !== null)
                <p class="w-full text-sm text-mute tabular-nums">{{ __('loans.can_take') }}: {{ Money::format($details['can_take']) }}</p>
            @endif
        </div>
        <x-loan-entry-fields :$form :$type :$accounts :$interestIsIn />
    </x-form-page>
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
