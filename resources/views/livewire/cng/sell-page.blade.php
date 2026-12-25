@use('App\Support\Money')
{{-- Costs are added in another tab, so the figures are read again on coming back. --}}
<div x-data x-on:visibilitychange.document="document.hidden || $wire.$refresh()">
    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(24rem,28rem)]">
        <x-form-page :button="__('parts.review_sale')" class="max-w-none!">
            <x-sale-fields :$form :$unit :$units :$customer :$customers :$discountTypes :$isKisti :$plan :$terms :$total :$accounts :$isAvailable />
        </x-form-page>
        <x-sale-sheet id="cng-details" :$unit :$costs :$terms :$total :$kisti :$isKisti :$isAvailable />
    </div>
    @if ($costs)
        {{-- On a small screen the sheet is below the form, so its two main figures stay in sight. --}}
        <a href="#cng-details" class="sticky bottom-0 z-10 mt-4 flex items-center justify-between gap-4 rounded-t-lg border border-line bg-white px-4 py-2.5 xl:hidden">
            <span><span class="block text-sm text-mute">{{ __('cng.total_actual_cost') }}</span><span class="font-semibold tabular-nums">{{ Money::format($unit->total_cost) }}</span></span>
            @if ($costs['profit'] !== null)
                @php($isLoss = str_starts_with($costs['profit'], '-'))
                <span><span class="block text-sm text-mute">{{ $isLoss ? __('cng.loss') : __('cng.profit') }}</span><span @class(['font-semibold tabular-nums', $isLoss ? 'text-act-pay' : 'text-brand-dark'])>{{ Money::format(ltrim($costs['profit'], '-')) }}</span></span>
            @endif
            <span class="text-sm font-medium text-brand-dark">{{ __('cng.see_details') }}</span>
        </a>
    @endif
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
