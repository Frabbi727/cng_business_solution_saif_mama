<div class="flex flex-col gap-4">
    @if ($payments->isNotEmpty() || ! App\Support\Money::isZero($due))
        <x-panel :title="__('expenses.payments')" class="max-w-3xl">
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('money.date') }}</th>
                    <th scope="col" class="max-sm:hidden">{{ __('money.account') }}</th>
                    <th scope="col" class="text-right">{{ __('money.amount') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </x-slot:head>
                @foreach ($payments as $payment)
                    <tr wire:key="payment-{{ $payment->id }}">
                        <td class="whitespace-nowrap tabular-nums">{{ $payment->date->format('d/m/Y') }}</td>
                        <td class="break-words max-sm:hidden">{{ $payment->linesInWords(App\Enums\PaymentPurpose::Payment) }}</td>
                        <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($payment->amount) }}</td>
                        <x-row-actions><x-icon-button icon="edit" :href="route('expenses.payments.edit', $payment)" :label="__('settings.edit')" /></x-row-actions>
                    </tr>
                @endforeach
                @unless (App\Support\Money::isZero($due))
                    <tr>
                        <td><a href="{{ route('expenses.unpaid') }}" class="font-medium text-brand-dark hover:underline">{{ __('expenses.unpaid') }}</a></td><td class="max-sm:hidden"></td>
                        <td class="text-right font-semibold whitespace-nowrap text-act-pay tabular-nums">{{ App\Support\Money::format($due) }}</td><td></td>
                    </tr>
                @endunless
            </x-list-table>
        </x-panel>
    @endif
    <x-correct-document :document="$expense" :amount="$expense->amount" :back="route('expenses.list')" :back-label="__('menu.expenses_list')"
        :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed" :$linked>
        <x-expense-fields :$form :$categories :$divisions :$months :$staff />
        <x-field name="form.note" :label="__('money.note')" maxlength="300" />
    </x-correct-document>
</div>
