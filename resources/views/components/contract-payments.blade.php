{{-- Every payment of a contract, newest first, down to the money received at the sale. Only the owner gets links to correct them. --}}
@props(['contract', 'payments', 'received'])
@use('App\Support\Money')
@php($isOwner = Gate::allows('owner'))
@php($hasDownPayment = ! Money::isZero($contract->down_payment))
@if ($payments->isEmpty() && ! $hasDownPayment)
    <x-empty icon="money">{{ __('common.no_entries') }}</x-empty>
@else
    <x-show-more :count="$payments->count()">
        <x-list-table>
            <x-slot:head>
                <th scope="col" class="max-sm:hidden">{{ __('money.date') }}</th>
                <th scope="col">{{ __('cng.payment') }}</th>
                <th scope="col" class="max-sm:hidden">{{ __('cng.received_in') }}</th>
                <th scope="col" class="max-md:hidden">{{ __('common.by') }}</th>
                <th scope="col" class="text-right">{{ __('money.amount') }}</th>
                <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
            </x-slot:head>
            @foreach ($payments as $payment)
                @php($accounts = $payment->linesInWords(App\Enums\PaymentPurpose::Payment))
                <tr wire:key="payment-{{ $payment->id }}" @if ($loop->index >= 10) x-show="all" x-cloak @endif @class(['text-mute line-through' => $payment->isCancelled()])>
                    <td class="whitespace-nowrap text-mute tabular-nums max-sm:hidden">{{ $payment->date->format('d/m/Y') }}</td>
                    <td>
                        @if ($isOwner)<a href="{{ $payment->correctionUrl() }}" class="font-medium break-words text-brand-dark hover:underline">{{ $payment->receipt_no }}</a>@else<span class="font-medium break-words">{{ $payment->receipt_no }}</span>@endif
                        @if ($payment->isCancelled())<x-badge tone="bad" class="ml-1">{{ __('parts.deleted') }}</x-badge>@endif
                        @if ($payment->note && ($isOwner || ! $payment->hasPrivateNote()))<p class="text-sm break-words text-mute">{{ $payment->note }}</p>@endif
                        <p class="text-sm text-mute tabular-nums sm:hidden">{{ $payment->date->format('d/m/Y') }}</p>
                        <p class="text-sm break-words text-mute sm:hidden">{{ $accounts }}</p>
                    </td>
                    <td class="break-words text-mute max-sm:hidden">{{ $accounts }}</td>
                    <td class="text-mute max-md:hidden">{{ $payment->creator->name }}</td>
                    <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ Money::format($payment->amount) }}</td>
                    <x-row-actions>
                        @unless ($payment->isCancelled())<x-icon-button icon="print" :href="route('print.receipts', $payment->operation_id)" :label="__('people.print_receipt')" />@endunless
                    </x-row-actions>
                </tr>
            @endforeach
            @if ($hasDownPayment)
                @php($accounts = $contract->linesInWords(App\Enums\PaymentPurpose::Payment))
                <tr @class(['text-mute line-through' => $contract->isCancelled()])>
                    <td class="whitespace-nowrap text-mute tabular-nums max-sm:hidden">{{ $contract->date->format('d/m/Y') }}</td>
                    <td>
                        <span class="font-medium">{{ __('cng.paid_at_sale') }}</span>
                        <p class="text-sm text-mute tabular-nums sm:hidden">{{ $contract->date->format('d/m/Y') }}</p>
                        <p class="text-sm break-words text-mute sm:hidden">{{ $accounts }}</p>
                    </td>
                    <td class="break-words text-mute max-sm:hidden">{{ $accounts }}</td>
                    <td class="text-mute max-md:hidden">{{ $contract->creator->name }}</td>
                    <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ Money::format($contract->down_payment) }}</td>
                    <td></td>
                </tr>
            @endif
            @unless ($contract->isCancelled())
                <x-slot:foot><th scope="row">{{ __('people.total_received') }}</th><td class="max-sm:hidden"></td><td class="max-sm:hidden"></td><td class="max-md:hidden"></td><td class="text-right whitespace-nowrap tabular-nums">{{ Money::format($received) }}</td><td></td></x-slot:foot>
            @endunless
        </x-list-table>
    </x-show-more>
@endif
