<div class="flex flex-col gap-4">
    @if ($payments->isNotEmpty() || ! App\Support\Money::isZero($due))
        <x-card :title="__('expenses.payments')" class="max-w-3xl">
            <ul class="divide-y divide-line">
                @foreach ($payments as $payment)
                    <li wire:key="payment-{{ $payment->id }}" class="flex items-center justify-between gap-4 py-3"><a href="{{ route('expenses.payments.edit', $payment) }}" class="min-w-0 break-words text-brand-dark hover:underline">{{ $payment->date->format('d/m/Y') }}, {{ $payment->linesInWords(App\Enums\PaymentPurpose::Payment) }}</a><span class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($payment->amount) }}</span></li>
                @endforeach
            </ul>
            @unless (App\Support\Money::isZero($due))<p class="mt-2">{{ __('expenses.unpaid') }} <span class="font-semibold text-act-pay tabular-nums">{{ App\Support\Money::format($due) }}</span>, <a href="{{ route('expenses.unpaid') }}" class="text-brand-dark hover:underline">{{ __('menu.expenses_unpaid') }}</a></p>@endunless
        </x-card>
    @endif
    <x-correct-document :document="$expense" :amount="$expense->amount" :back="route('expenses.list')" :back-label="__('menu.expenses_list')"
        :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed" :$linked>
        <x-expense-fields :$form :$categories :$divisions :$months :$staff />
        <x-field name="form.note" :label="__('money.note')" maxlength="300" />
    </x-correct-document>
</div>
