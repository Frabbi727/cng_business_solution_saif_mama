@use('App\Support\Money')
@use('App\Enums\PaymentPurpose')
<div class="flex flex-col gap-4">
    <x-item-error />
    <x-record name="borrower" :title="$borrower->name" :tabs="['lendings' => [__('loans.lendings'), $lendings->count()], 'back' => [__('loans.payments'), $payments->count()]]">
        <x-slot:about>
            @if ($borrower->phone)<x-about-line icon="phone" :href="'tel:'.$borrower->phone">{{ $borrower->phone }}</x-about-line>@endif
            @if ($borrower->note)<x-about-line icon="list">{{ $borrower->note }}</x-about-line>@endif
        </x-slot:about>
        <x-slot:actions>
            @unless (Money::isZero($totals['left']))<x-button :href="route('loans.lent.receive', ['borrower' => $borrower->id])"><x-icon name="in" />{{ __('loans.money_back') }}</x-button>@endunless
            <x-button variant="plain" :href="route('loans.lent.new', ['borrower' => $borrower->id])"><x-icon name="plus" />{{ __('loans.lend') }}</x-button>
            <div class="flex">
                <x-icon-button icon="edit" :href="route('loans.lent.borrowers.edit', $borrower)" :label="__('loans.change_borrower')" />
                @if ($lendings->isEmpty())<x-icon-button icon="trash" wire:click="askToDelete" :label="__('settings.delete')" class="hover:bg-act-pay/10! hover:text-act-pay!" />@endif
            </div>
        </x-slot:actions>
        <x-slot:figures>
            <x-figure :label="__('loans.still_out')" :value="Money::format($totals['left'])" />
            @unless (Money::isZero($totals['overdue']))<x-figure :label="__('loans.overdue')" :value="Money::format($totals['overdue'])" tone="bad" />@endunless
            <x-figure :label="__('loans.total_lent')" :value="Money::format($totals['lent'])" />
            <x-figure :label="__('loans.came_back')" :value="Money::format($totals['back'])" />
            @unless (Money::isZero($totals['waived']))<x-figure :label="__('loans.waived')" :value="Money::format($totals['waived'])" />@endunless
            <x-figure :label="__('loans.interest_received')" :value="Money::format($totals['interest'])" />
        </x-slot:figures>
        <x-tab-panel name="lendings" first>
            <x-panel>
                @if ($lendings->isEmpty())
                    <x-empty icon="loans">{{ __('loans.nothing_lent') }}</x-empty>
                @else
                    <x-list-table>
                        <x-slot:head>
                            <th scope="col">{{ __('money.date') }}</th>
                            <th scope="col" class="max-sm:hidden">{{ __('loans.due_back') }}</th>
                            <th scope="col" class="text-right max-sm:hidden">{{ __('loans.total_lent') }}</th>
                            <th scope="col" class="text-right max-md:hidden">{{ __('loans.came_back') }}</th>
                            <th scope="col" class="text-right">{{ __('loans.still_out') }}</th>
                            <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
                        </x-slot:head>
                        @foreach ($lendings as $lending)
                            @php($sum = $sums[$lending->id])
                            <tr wire:key="lending-{{ $lending->id }}" @class(['text-mute line-through' => $lending->isCancelled()])>
                                <td>
                                    <a href="{{ $lending->correctionUrl() }}" class="font-medium whitespace-nowrap text-brand-dark tabular-nums hover:underline">{{ $lending->date->format('d/m/Y') }}</a>
                                    @if ($lending->isCancelled())<x-badge tone="bad" class="ml-1">{{ __('parts.deleted') }}</x-badge>@else<x-badge :tone="$states[$lending->id]->tone()" class="ml-1">{{ $states[$lending->id]->label() }}</x-badge>@endif
                                    @if ($lending->description)<p class="break-words">{{ $lending->description }}</p>@endif
                                    @if ($lending->note)<p class="text-sm break-words text-mute">{{ $lending->note }}</p>@endif
                                    <p class="text-sm break-words text-mute">{{ $lending->already_running ? __('loans.already_running') : $lending->linesInWords(PaymentPurpose::Payment) }}</p>
                                    @unless (Money::isZero($sum['interest_left']))<p class="text-sm text-mute tabular-nums">{{ __('loans.interest_left') }}: {{ Money::format($sum['interest_left']) }}</p>@endunless
                                    @unless (Money::isZero($sum['waived']))<p class="text-sm text-mute tabular-nums">{{ __('loans.waived') }}: {{ Money::format($sum['waived']) }}</p>@endunless
                                    <p class="text-sm text-mute tabular-nums sm:hidden">{{ __('loans.total_lent') }} {{ Money::format($lending->amount) }}@if ($lending->return_date)<br>{{ __('loans.due_back') }}: {{ $lending->return_date->format('d/m/Y') }}@endif</p>
                                    @unless (Money::isZero($sum['left']))<a href="{{ route('loans.lent.lendings.waive', $lending) }}" class="inline-flex min-h-11 items-center text-sm font-medium text-brand-dark hover:underline">{{ __('loans.waive_rest') }}</a>@endunless
                                </td>
                                <td class="whitespace-nowrap text-mute tabular-nums max-sm:hidden">{{ $lending->return_date?->format('d/m/Y') ?? __('loans.no_date') }}</td>
                                <td class="text-right whitespace-nowrap tabular-nums max-sm:hidden">{{ Money::format($lending->amount) }}</td>
                                <td class="text-right whitespace-nowrap tabular-nums max-md:hidden">{{ Money::format($sum['back']) }}</td>
                                <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ Money::format($sum['left']) }}</td>
                                <x-row-actions>
                                    @unless (Money::isZero($sum['left']) && Money::isZero($sum['interest_left']))<x-icon-button icon="in" :href="route('loans.lent.receive', ['lending' => $lending->id])" :label="__('loans.money_back').': '.$lending->date->format('d/m/Y')" />@endunless
                                    <x-icon-button icon="edit" :href="$lending->correctionUrl()" :label="__('settings.edit').' '.$lending->date->format('d/m/Y')" class="max-sm:hidden" />
                                </x-row-actions>
                            </tr>
                        @endforeach
                    </x-list-table>
                @endif
            </x-panel>
        </x-tab-panel>
        <x-tab-panel name="back">
            <x-panel>
                @if ($payments->isEmpty())
                    <x-empty icon="money">{{ __('common.no_entries') }}</x-empty>
                @else
                    <x-list-table>
                        <x-slot:head>
                            <th scope="col">{{ __('money.date') }}</th>
                            <th scope="col" class="text-right max-sm:hidden">{{ __('loans.principal') }}</th>
                            <th scope="col" class="text-right max-sm:hidden">{{ __('loans.interest') }}</th>
                            <th scope="col" class="text-right">{{ __('money.amount') }}</th>
                            <th scope="col" class="max-sm:hidden"><span class="sr-only">{{ __('common.actions') }}</span></th>
                        </x-slot:head>
                        @foreach ($payments as $payment)
                            <tr wire:key="back-{{ $payment->id }}" @class(['text-mute line-through' => $payment->isCancelled()])>
                                <td>
                                    <a href="{{ $payment->correctionUrl() }}" class="font-medium whitespace-nowrap text-brand-dark tabular-nums hover:underline">{{ $payment->date->format('d/m/Y') }}</a>
                                    @if ($payment->is_waived)<x-badge class="ml-1">{{ __('loans.waived') }}</x-badge>@endif
                                    @if ($payment->isCancelled())<x-badge tone="bad" class="ml-1">{{ __('parts.deleted') }}</x-badge>@endif
                                    <p class="text-sm break-words text-mute">{{ collect([$payment->lending->description, $payment->is_waived ? null : $payment->linesInWords(PaymentPurpose::Payment), $payment->note, $payment->creator->name])->filter()->join(', ') }}</p>
                                    <p class="text-sm text-mute tabular-nums sm:hidden">{{ __('loans.principal') }} {{ Money::format($payment->principal) }}<br>{{ __('loans.interest') }} {{ Money::format($payment->interest) }}</p>
                                </td>
                                <td class="text-right whitespace-nowrap tabular-nums max-sm:hidden">{{ Money::format($payment->principal) }}</td>
                                <td class="text-right whitespace-nowrap tabular-nums max-sm:hidden">{{ Money::format($payment->interest) }}</td>
                                <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ Money::format($payment->amount) }}</td>
                                <td class="w-px py-1! max-sm:hidden"><x-icon-button icon="edit" :href="$payment->correctionUrl()" :label="__('settings.edit').' '.$payment->date->format('d/m/Y')" /></td>
                            </tr>
                        @endforeach
                    </x-list-table>
                @endif
            </x-panel>
        </x-tab-panel>
    </x-record>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
