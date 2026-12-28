@use('App\Support\Money')
<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center justify-between gap-4 rounded-lg border border-line bg-white p-4">
        <dl class="grid grid-cols-2 gap-x-6 gap-y-3 sm:flex sm:gap-x-12">
            <x-figure :label="__('loans.owed_now')" :value="Money::format($totals['owed'])" />
            <x-figure :label="__('loans.each_month')" :value="Money::format($totals['monthly'])" />
            <x-figure :label="__('loans.overdue')" :value="Money::format($totals['overdue'])" :tone="Money::isZero($totals['overdue']) ? '' : 'bad'" />
        </dl>
        <x-button :href="route('loans.taken.new')" class="max-sm:w-full"><x-icon name="plus" />{{ __('loans.add_loan') }}</x-button>
        @if ($next)
            <div class="flex w-full flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                <p class="min-w-0 break-words"><span class="block text-sm text-mute">{{ __('loans.next_payment') }}</span><span class="font-semibold tabular-nums">{{ $next['loan']->name }}, {{ Carbon\CarbonImmutable::parse($next['details']['next']['due_date'])->format('d/m/Y') }}, {{ Money::format($next['details']['next']['left']) }}</span></p>
                <x-button variant="plain" :href="route('loans.taken.pay', $next['loan'])"><x-icon name="out" />{{ __('enums.loan_entry_type.repaid') }}</x-button>
            </div>
        @endif
    </div>
    <x-tabs name="loans" :tabs="['open' => [__('enums.loan_state.active'), $open->count()], 'completed' => [__('enums.loan_state.completed'), $completed->count()]]">
        <x-tab-panel name="open" first><x-loan-list :rows="$open" :empty="__('loans.no_loans')" /></x-tab-panel>
        <x-tab-panel name="completed"><x-loan-list :rows="$completed" :empty="__('loans.none_completed')" /></x-tab-panel>
    </x-tabs>
</div>
