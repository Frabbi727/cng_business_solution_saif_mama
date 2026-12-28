@use('App\Support\Money')
@use('App\Enums\LoanEntryType')
@use('App\Enums\KistiState')
@use('App\Enums\PaymentPurpose')
@php($isOwed = ! Money::isZero($details['owed']))
@php($isClosed = $loan->closed_at !== null)
@php($hasSchedule = $details['rows'] !== [])
<div class="flex flex-col gap-4">
    <x-item-error />
    <x-record name="loan" :title="$loan->name" :state="$details['state']->label()" :tone="$details['state']->tone()"
        :tabs="[...($hasSchedule ? ['schedule' => __('loans.schedule')] : []), 'history' => [__('loans.history'), $entries->count()], 'about' => __('loans.about')]">
        <x-slot:about><span>{{ $loan->lender }}, {{ $loan->kind->label() }}</span></x-slot:about>
        <x-slot:actions>
            @if ($isOwed)<x-button :href="route('loans.taken.pay', $loan)"><x-icon name="out" />{{ __($hasSchedule ? 'loans.pay_installment' : 'loans.do.repaid') }}</x-button>@endif
            @if ($loan->isCc() && ! $isClosed)
                <x-button variant="plain" :href="route('loans.taken.take', $loan)"><x-icon name="in" />{{ __('loans.do.taken') }}</x-button>
                <x-button variant="plain" :href="route('loans.taken.interest', $loan)"><x-icon name="plus" />{{ __('loans.do.interest') }}</x-button>
            @endif
            <x-more-menu>
                @unless ($loan->isCc())
                    <x-menu-item icon="in" :href="route('loans.taken.take', $loan)">{{ __('loans.do.taken') }}</x-menu-item>
                    <x-menu-item icon="plus" :href="route('loans.taken.interest', $loan)">{{ __('loans.do.interest') }}</x-menu-item>
                    @if ($isOwed)<x-menu-item icon="calendar" :href="route('loans.taken.plan', $loan)">{{ __($loan->plan ? 'loans.change_plan' : 'loans.make_plan') }}</x-menu-item>@endif
                @endunless
                @if ($isOwed)<x-menu-item icon="check" :href="route('loans.taken.waive', $loan)">{{ __('loans.do.waived') }}</x-menu-item>@endif
                <x-menu-item icon="edit" :href="route('loans.taken.edit', $loan)">{{ __('loans.change_loan') }}</x-menu-item>
                @if ($loan->isCc() && ($isClosed || ! $isOwed))<x-menu-item icon="power" wire:click="askToClose">{{ __($isClosed ? 'loans.open_again' : 'loans.close') }}</x-menu-item>@endif
                @unless ($hasStanding)<x-menu-item icon="trash" danger wire:click="askToDelete">{{ __('settings.delete') }}</x-menu-item>@endunless
            </x-more-menu>
        </x-slot:actions>
        @if ($details['was_running'] || ! $details['fits'])
            <x-slot:notice>
                @if ($details['was_running'])<p class="text-sm text-mute">{{ __('loans.was_running') }}</p>@endif
                @unless ($details['fits'])
                    <div class="mt-2 flex flex-wrap items-center justify-between gap-3 rounded-md bg-sun px-3 py-2 text-sun-ink"><p class="min-w-0 flex-1 basis-60 text-sm font-medium">{{ __('loans.plan_does_not_fit') }}</p><x-button variant="plain" :href="route('loans.taken.plan', $loan)">{{ __('loans.change_plan') }}</x-button></div>
                @endunless
            </x-slot:notice>
        @endif
        <x-slot:figures>
            <x-figure :label="__('loans.owed')" :value="Money::format($details['owed'])" />
            @unless (Money::isZero($details['overdue']))<x-figure :label="__('loans.overdue')" :value="Money::format($details['overdue'])" tone="bad" />@endunless
            @if ($loan->approved_amount !== null)<x-figure :label="__($loan->isCc() ? 'loans.limit' : 'loans.approved')" :value="Money::format($loan->approved_amount)" />@endif
            @if ($details['can_take'] !== null && ! $isClosed)<x-figure :label="__('loans.can_take')" :value="Money::format($details['can_take'])" />@endif
            <x-figure :label="__('loans.taken')" :value="Money::format($details['taken'])" />
            <x-figure :label="__('loans.principal_repaid')" :value="Money::format($details['repaid'])" />
            @unless (Money::isZero($details['waived']))<x-figure :label="__('loans.waived')" :value="Money::format($details['waived'])" />@endunless
            <x-figure :label="__('loans.interest')" :value="Money::format($details['interest'])" />
            @if ($hasSchedule && $isOwed)<x-figure :label="__('loans.left_count')" :value="(string) $details['left_count']" />@endif
        </x-slot:figures>
        @if ($hasSchedule)
            <x-tab-panel name="schedule" first>
                <x-panel>
                    <x-list-table>
                        <x-slot:head>
                            <th scope="col" class="max-sm:hidden">#</th>
                            <th scope="col">{{ __('loans.due_on') }}</th>
                            <th scope="col" class="text-right max-lg:hidden">{{ __('loans.loan_principal') }}</th>
                            <th scope="col" class="text-right max-lg:hidden">{{ __('loans.interest') }}</th>
                            <th scope="col" class="text-right">{{ __('loans.installment') }}</th>
                            <th scope="col" class="text-right max-sm:hidden">{{ __('loans.paid') }}</th>
                            <th scope="col" class="text-right max-sm:hidden">{{ __('loans.left_to_pay') }}</th>
                        </x-slot:head>
                        @foreach ($details['rows'] as $row)
                            @php($isPaid = $row['state'] === KistiState::Paid)
                            @php($isLate = $isOwed && $row['state'] === KistiState::Overdue)
                            <tr wire:key="row-{{ $row['number'] }}" @class(['bg-brand-pale' => $isPaid, 'bg-act-pay/5' => $isLate, 'text-mute' => ! $isOwed && ! $isPaid])>
                                <td class="w-px text-mute tabular-nums max-sm:hidden">{{ $row['number'] }}</td>
                                <td>
                                    <span class="whitespace-nowrap tabular-nums">{{ Carbon\CarbonImmutable::parse($row['due_date'])->format('d/m/Y') }}</span>
                                    @if ($isOwed || $isPaid)<x-badge :tone="$row['state']->tone()" class="ml-1">{{ $row['state']->label() }}</x-badge>@endif
                                    <p class="text-sm text-mute tabular-nums lg:hidden">{{ __('loans.loan_principal') }} {{ Money::format($row['principal']) }}<br>{{ __('loans.interest') }} {{ Money::format($row['interest']) }}</p>
                                </td>
                                <td class="text-right whitespace-nowrap tabular-nums max-lg:hidden">{{ Money::format($row['principal']) }}</td>
                                <td class="text-right whitespace-nowrap tabular-nums max-lg:hidden">{{ Money::format($row['interest']) }}</td>
                                <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ Money::format($row['amount']) }}@unless ($isPaid || Money::isZero($row['covered']))<span class="block text-sm font-normal text-mute sm:hidden">{{ __('loans.paid') }} {{ Money::format($row['covered']) }}</span>@endunless</td>
                                <td class="text-right whitespace-nowrap tabular-nums max-sm:hidden">{{ Money::format($row['covered']) }}</td>
                                <td class="text-right whitespace-nowrap tabular-nums max-sm:hidden">{{ Money::format($isOwed ? Money::sub($row['amount'], $row['covered']) : '0') }}</td>
                            </tr>
                        @endforeach
                    </x-list-table>
                </x-panel>
            </x-tab-panel>
        @endif
        <x-tab-panel name="history" :first="! $hasSchedule">
            <x-panel>
                @if ($entries->isEmpty())
                    <x-empty icon="loans">{{ __('common.no_entries') }}</x-empty>
                @else
                    <x-list-table>
                        <x-slot:head>
                            <th scope="col">{{ __('money.date') }}</th>
                            <th scope="col" class="text-right max-sm:hidden">{{ __('loans.loan_principal') }}</th>
                            <th scope="col" class="text-right max-sm:hidden">{{ __('loans.interest') }}</th>
                            <th scope="col" class="text-right">{{ __('money.amount') }}</th>
                            <th scope="col" class="max-sm:hidden"><span class="sr-only">{{ __('common.actions') }}</span></th>
                        </x-slot:head>
                        @foreach ($entries as $entry)
                            @php($isRepaid = $entry->type === LoanEntryType::Repaid)
                            <tr wire:key="entry-{{ $entry->id }}" @class(['text-mute line-through' => $entry->isCancelled()])>
                                <td>
                                    <a href="{{ $entry->correctionUrl() }}" class="font-medium text-brand-dark hover:underline"><span class="whitespace-nowrap tabular-nums">{{ $entry->date->format('d/m/Y') }}</span> {{ $entry->type->label() }}</a>
                                    @if ($entry->isCancelled())<x-badge tone="bad" class="ml-1">{{ __('parts.deleted') }}</x-badge>@endif
                                    <p class="text-sm break-words text-mute">{{ collect([$entry->type->movesMoney() ? $entry->linesInWords(PaymentPurpose::Payment) : null, $entry->note, $entry->creator->name])->filter()->join(', ') }}</p>
                                    @if ($isRepaid)<p class="text-sm text-mute tabular-nums sm:hidden">{{ __('loans.loan_principal') }} {{ Money::format($entry->principal) }}<br>{{ __('loans.interest') }} {{ Money::format($entry->interest) }}</p>@endif
                                </td>
                                <td class="text-right whitespace-nowrap tabular-nums max-sm:hidden">{{ $isRepaid ? Money::format($entry->principal) : '' }}</td>
                                <td class="text-right whitespace-nowrap tabular-nums max-sm:hidden">{{ $isRepaid ? Money::format($entry->interest) : '' }}</td>
                                <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ Money::format($entry->amount) }}</td>
                                <td class="w-px py-1! max-sm:hidden"><x-icon-button icon="edit" :href="$entry->correctionUrl()" :label="__('settings.edit').' '.$entry->date->format('d/m/Y')" /></td>
                            </tr>
                        @endforeach
                    </x-list-table>
                @endif
            </x-panel>
        </x-tab-panel>
        <x-tab-panel name="about">
            <x-card :title="__('loans.about')">
                <dl class="grid gap-x-8 gap-y-3 sm:grid-cols-2">
                    @foreach (array_filter([
                        __('loans.began_on') => $loan->date->format('d/m/Y'),
                        __('loans.rate') => $loan->interest_rate === null ? null : $loan->interest_rate.'%',
                        __('loans.reference') => $loan->reference,
                        __('loans.end_date') => $loan->end_date?->format('d/m/Y'),
                        __('money.note') => $loan->note,
                    ]) as $label => $value)
                        <div class="min-w-0"><dt class="text-sm text-mute">{{ $label }}</dt><dd class="font-medium break-words">{{ $value }}</dd></div>
                    @endforeach
                </dl>
                @if ($olderPlans->isNotEmpty())
                    <h3 class="mt-4 font-semibold">{{ __('loans.older_plans') }}</h3>
                    <ul class="mt-1 flex flex-col gap-1 text-mute tabular-nums">
                        @foreach ($olderPlans as $plan)
                            <li wire:key="plan-{{ $plan->id }}">{{ $plan->starts_on->format('d/m/Y') }}: {{ $plan->installments }} × {{ Money::format($plan->installment_amount ?? $plan->principal) }}, {{ __('loans.every.'.$plan->every_months) }}, {{ __('loans.first_due_date') }} {{ $plan->first_due_date->format('d/m/Y') }}</li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </x-tab-panel>
    </x-record>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
