@use('App\Support\Money')
@use('App\Enums\ContractStatus')
<div class="flex flex-col gap-4">
    <x-item-error />
    <x-record name="contract" :title="$contract->contract_no" :state="$contract->status->label()" :tone="$contract->status->tone()" :tabs="array_filter([
        'schedule' => $position['schedule'] === [] ? null : [__('cng.schedule'), count($position['schedule'])],
        'events' => $events->isEmpty() ? null : [__('cng.after_sale'), $events->count()],
        'changes' => Gate::allows('owner') ? __('filters.history') : null,
    ])">
        <x-slot:about>
            <x-about-line icon="person" :href="route('people.customers.show', $contract->customer)">{{ $contract->customer->name }}</x-about-line>
            <x-about-line icon="phone" :href="'tel:'.$contract->customer->phone">{{ $contract->customer->phone }}</x-about-line>
            <x-about-line icon="cng" :href="route('cng.stock.show', $contract->unit)">{{ $contract->unit->name() }}, {{ $contract->unit->chassis_no }} / {{ $contract->unit->engine_no }}</x-about-line>
            <x-about-line icon="calendar">{{ $contract->date->format('d/m/Y') }}</x-about-line>
        </x-slot:about>
        @unless ($contract->isCancelled())
            <x-slot:actions>
                @if ($contract->status === ContractStatus::Active)<x-button :href="route('money.receive', ['customer' => $contract->customer_id])"><x-icon name="money" />{{ __('menu.money_receive') }}</x-button>@endif
                <x-button variant="plain" :href="route('print.contracts', $contract)"><x-icon name="print" />{{ __('common.print') }}</x-button>
                @can('owner')
                    <x-more-menu>
                        @if ($contract->status === ContractStatus::Active)
                            <x-menu-item icon="check" wire:click="start('settle')">{{ __('cng.settle') }}</x-menu-item>
                            <x-menu-item icon="minus" wire:click="start('waive')">{{ __('enums.adjustment_type.waiver') }}</x-menu-item>
                            <x-menu-item icon="plus" wire:click="start('fee')">{{ __('enums.adjustment_type.charge') }}</x-menu-item>
                            <x-menu-item icon="calendar" wire:click="start('dates')">{{ __('enums.item_type.contract_reschedule') }}</x-menu-item>
                        @endif
                        <x-menu-item icon="edit" :href="route('cng.contracts.edit', $contract)">{{ __('cng.correct_sale') }}</x-menu-item>
                        @if ($contract->status !== ContractStatus::Returned)<x-menu-item icon="undo" danger wire:click="start('return')">{{ __('enums.item_type.contract_return') }}</x-menu-item>@endif
                    </x-more-menu>
                @endcan
            </x-slot:actions>
        @endunless
        <x-slot:notice>
            @if ($contract->isCancelled())
                <div class="mb-2 rounded-lg bg-act-pay/10 px-4 py-3">
                    <p class="font-semibold text-act-pay">{{ __('money.already_deleted') }}</p>
                    @can('owner')<p>{{ __('money.deleted_by', ['name' => $contract->canceller->name, 'time' => $contract->cancelled_at->format('d/m/Y H:i')]) }} {{ __('filters.reason') }}: {{ $contract->cancel_reason }}</p>@endcan
                </div>
            @endif
            <p class="text-sm break-words text-mute">{{ __('money.written_by', ['name' => $contract->creator->name, 'time' => $contract->created_at->format('d/m/Y H:i')]) }}@if ($contract->note)<span class="block text-ink">{{ __('money.note') }}: {{ $contract->note }}</span>@endif</p>
        </x-slot:notice>
        <x-slot:figures>
            <x-figure :label="__('people.baki')" :value="Money::format($position['due'])" :tone="Money::isZero($position['due']) ? '' : 'bad'" />
            <x-figure :label="__('cng.sale_price')" :value="Money::format($contract->sale_price)" />
            @unless (Money::isZero($contract->discount_amount))<x-figure :label="__('cng.discount')" :value="Money::format($contract->discount_amount)" />@endunless
            <x-figure :label="__('cng.down_payment')" :value="Money::format($contract->down_payment)" />
            @if ($contract->tenure_months > 0)
                <x-figure :label="__('cng.interest')" :value="Money::format($contract->interest_total)" />
                <x-figure :label="__('cng.total_payable')" :value="Money::format(Money::add($contract->principal, $contract->interest_total))" />
            @endif
            @if ($profit !== null && ! $contract->isCancelled())
                <x-figure :label="__('cng.total_cost')" :value="Money::format($contract->unit_cost)" :title="__('cng.only_owner_sees')" />
                <x-figure :label="__('cng.profit_without_interest')" :value="Money::format($profit)" :tone="str_starts_with($profit, '-') ? 'bad' : 'good'" :title="__('cng.only_owner_sees')" />
            @endif
        </x-slot:figures>
        @can('owner')
            @if ($change !== '')
                <x-card :title="match ($change) {
                    'settle' => __('cng.settle'),
                    'waive' => __('enums.adjustment_type.waiver'),
                    'fee' => __('enums.adjustment_type.charge'),
                    'dates' => __('enums.item_type.contract_reschedule'),
                    default => __('enums.item_type.contract_return'),
                }">
                    <form wire:submit="save" wire:key="change-{{ $change }}" class="flex flex-col gap-4">
                        <x-contract-change-fields :$change :$form :$accounts />
                        <x-field name="form.reason" :label="__('money.reason')" maxlength="300" />
                        @if ($outcome !== null)
                            <dl class="grid grid-cols-2 gap-4 rounded-xl bg-brand-pale p-4 sm:grid-cols-3">
                                @isset($outcome['maf'])<x-amount :label="__('enums.adjustment_type.waiver')" :value="$outcome['maf']" />@endisset
                                @isset($outcome['interest'])<x-amount :label="__('cng.maf_from_interest')" :value="$outcome['interest']" />@endisset
                                @isset($outcome['loss'])<x-amount :label="__('cng.loss')" :value="$outcome['loss']" />@endisset
                                @isset($outcome['gain'])<x-amount :label="__('cng.gain')" :value="$outcome['gain']" />@endisset
                            </dl>
                        @endif
                        <div class="flex flex-wrap gap-3"><x-button type="submit">{{ __('common.save') }}</x-button><x-button variant="plain" wire:click="stop">{{ __('common.cancel') }}</x-button></div>
                    </form>
                </x-card>
            @endif
        @endcan
        @if ($position['schedule'] !== [])
            <x-tab-panel name="schedule" first>
                <x-panel>
                    <x-list-table>
                        <x-slot:head>
                            <th scope="col">#</th>
                            <th scope="col">{{ __('money.date') }}</th>
                            <th scope="col">{{ __('cng.status') }}</th>
                            <th scope="col" class="text-right max-sm:hidden">{{ __('cng.covered') }}</th>
                            <th scope="col" class="text-right">{{ __('money.amount') }}</th>
                        </x-slot:head>
                        @foreach ($position['schedule'] as $row)
                            <tr wire:key="kisti-{{ $row['number'] }}">
                                <td class="w-px text-mute tabular-nums">{{ $row['number'] }}</td>
                                <td class="whitespace-nowrap tabular-nums">{{ Carbon\CarbonImmutable::parse($row['due_date'])->format('d/m/Y') }}</td>
                                <td><x-badge :tone="$row['state']->tone()">{{ $row['state']->label() }}</x-badge></td>
                                <td class="text-right whitespace-nowrap text-mute tabular-nums max-sm:hidden">@unless (Money::isZero($row['covered'])){{ Money::format($row['covered']) }}@endunless</td>
                                <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ Money::format($row['amount']) }}</td>
                            </tr>
                        @endforeach
                    </x-list-table>
                </x-panel>
            </x-tab-panel>
        @endif
        @if ($events->isNotEmpty())<x-tab-panel name="events" :first="$position['schedule'] === []"><x-panel><x-contract-events :$events /></x-panel></x-tab-panel>@endif
        @can('owner')<x-tab-panel name="changes" :first="$position['schedule'] === [] && $events->isEmpty()"><x-entry-history :entry="$contract" /></x-tab-panel>@endcan
    </x-record>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
