@use('App\Support\Money')
@use('App\Enums\ContractStatus')
@use('App\Enums\InterestMode')
<div class="flex flex-col gap-4">
    <x-item-error />
    <x-record name="contract" :title="$contract->contract_no" :state="$contract->status->label()" :tone="$contract->status->tone()" :tabs="array_filter([
        'overview' => __('cng.overview'),
        'schedule' => $position['schedule'] === [] ? null : [__('cng.schedule'), count($position['schedule'])],
        'payments' => [__('cng.payments'), $payments->count() + (Money::isZero($contract->down_payment) ? 0 : 1)],
        'events' => [__('cng.transactions'), $events->count() + 1],
        'changes' => Gate::allows('owner') ? __('menu.activity') : null,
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
        @if ($contract->isCancelled() || $contract->note)
        <x-slot:notice>
            @if ($contract->isCancelled())
                <div class="mb-2 rounded-lg bg-act-pay/10 px-4 py-3">
                    <p class="font-semibold text-act-pay">{{ __('money.already_deleted') }}</p>
                    @can('owner')<p>{{ __('money.deleted_by', ['name' => $contract->canceller->name, 'time' => $contract->cancelled_at->format('d/m/Y H:i')]) }} {{ __('filters.reason') }}: {{ $contract->cancel_reason }}</p>@endcan
                </div>
            @endif
            @if ($contract->note)<p class="break-words">{{ __('money.note') }}: {{ $contract->note }}</p>@endif
        </x-slot:notice>
        @endif
        <x-slot:figures>
            <x-figure :label="__('cng.total_value')" :value="Money::format($totalValue)" />
            <x-figure :label="__('people.total_received')" :value="Money::format($received)" tone="good" />
            @unless (Money::isZero($position['waived']))<x-figure :label="__('enums.adjustment_type.waiver')" :value="Money::format($position['waived'])" />@endunless
            <x-figure :label="__('people.baki')" :value="Money::format($position['due'])" :tone="Money::isZero($position['due']) ? '' : 'bad'" />
            @unless (Money::isZero($position['overdue']))<x-figure :label="__('cng.overdue')" :value="Money::format($position['overdue'])" tone="bad" />@endunless
            @unless (Money::isZero($position['today']))<x-figure :label="__('cng.due_today')" :value="Money::format($position['today'])" tone="bad" />@endunless
            @if ($position['next'])<x-figure :label="__('cng.next_kisti')" :value="Money::format($position['next']['amount'])">{{ Carbon\CarbonImmutable::parse($position['next']['date'])->format('d/m/Y') }}</x-figure>@endif
        </x-slot:figures>
        @if (in_array($contract->status, [ContractStatus::Active, ContractStatus::Closed], true))
            <x-slot:meter><x-money-bar :parts="['received' => $received, 'waived' => $position['waived'], 'due' => $position['due']]" /></x-slot:meter>
        @endif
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
        <x-tab-panel name="overview" first class="lg:grid lg:grid-cols-2 lg:items-start">
            <div class="flex min-w-0 flex-col gap-4">
                <x-panel :title="__('cng.money_summary')">
                    <dl class="px-4 py-3">
                        <x-sheet-line :label="__('cng.sale_price')" :value="$contract->sale_price" />
                        @unless (Money::isZero($contract->discount_amount))<x-sheet-line :label="__('cng.discount')" :value="$contract->discount_amount" sign="−" />@endunless
                        <x-sheet-line :label="__('cng.paid_at_sale')" :value="$contract->down_payment" sign="−" part="received" />
                        @if ($contract->tenure_months > 0)
                            <x-sheet-line :label="__('cng.principal')" :value="$contract->principal" sign="=" />
                            <x-sheet-line :label="__('cng.interest')" :value="$contract->interest_total" sign="+" />
                            <x-sheet-line :label="__('cng.total_payable')" :value="Money::add($contract->principal, $contract->interest_total)" sign="=" strong />
                            @unless (Money::isZero($position['charged']))<x-sheet-line :label="__('enums.adjustment_type.charge')" :value="$position['charged']" sign="+" />@endunless
                            <x-sheet-line :label="__('cng.paid_after_sale')" :value="$position['paid']" sign="−" part="received" />
                            @unless (Money::isZero($position['waived']))<x-sheet-line :label="__('enums.adjustment_type.waiver')" :value="$position['waived']" sign="−" part="waived" />@endunless
                        @endif
                        <x-sheet-line :label="__('people.baki')" :value="$position['due']" :tone="Money::isZero($position['due']) ? '' : 'bad'" :part="Money::isZero($position['due']) ? null : 'due'" strong>@if ($contract->status === ContractStatus::Returned){{ __('cng.due_ended') }}@endif</x-sheet-line>
                    </dl>
                </x-panel>
                @if ($profit !== null && ! $contract->isCancelled())
                    <x-panel :title="__('cng.cost_and_profit')">
                        <x-slot:actions><span class="text-sm text-mute">{{ __('cng.only_owner_sees') }}</span></x-slot:actions>
                        <dl class="px-4 py-3">
                            <x-sheet-line :label="__('cng.total_cost')" :value="$contract->unit_cost" />
                            <x-sheet-line :label="__('cng.profit_without_interest')" :value="$profit" :tone="str_starts_with($profit, '-') ? 'bad' : 'good'" strong />
                        </dl>
                    </x-panel>
                @endif
            </div>
            <div class="flex min-w-0 flex-col gap-4">
                <x-panel :title="__('cng.latest_transactions')">
                    <x-slot:actions><button type="button" x-on:click="tab = 'events'" class="min-h-control font-medium text-brand-dark hover:underline">{{ __('common.show_all') }}</button></x-slot:actions>
                    <ul class="divide-y divide-line">
                        @foreach ($events->take(4) as $event)
                            <li wire:key="latest-{{ $event->sequence }}" @class(['flex items-baseline justify-between gap-4 px-4 py-2.5', 'text-mute line-through' => $event->isCancelled()])>
                                <span class="min-w-0"><span class="block break-words">{{ $event->entryTitle() }}</span><span class="text-sm text-mute tabular-nums">{{ $event->date->format('d/m/Y') }}</span></span>
                                @unless (Money::isZero($event->shownAmount()) || ($event->hasPrivateAmount() && Gate::denies('owner')))<span class="shrink-0 font-semibold whitespace-nowrap tabular-nums">{{ Money::format($event->shownAmount()) }}</span>@endunless
                            </li>
                        @endforeach
                        @if ($events->count() < 4)
                            <li class="flex items-baseline justify-between gap-4 px-4 py-2.5">
                                <span class="min-w-0"><span class="block break-words">{{ $contract->entryTitle() }}</span><span class="text-sm text-mute tabular-nums">{{ $contract->date->format('d/m/Y') }}</span></span>
                                <span class="shrink-0 font-semibold whitespace-nowrap tabular-nums">{{ Money::format($contract->netPrice()) }}</span>
                            </li>
                        @endif
                    </ul>
                </x-panel>
                <x-panel :title="__('cng.contract_details')">
                    <dl class="px-4 py-3 [&>div]:flex [&>div]:justify-between [&>div]:gap-4 [&>div]:py-1 [&_dd]:text-right [&_dd]:break-words [&_dt]:shrink-0 [&_dt]:text-mute">
                        <div><dt>{{ __('cng.chassis_no') }}</dt><dd>{{ $contract->unit->chassis_no }}</dd></div>
                        <div><dt>{{ __('cng.engine_no') }}</dt><dd>{{ $contract->unit->engine_no }}</dd></div>
                        @if ($contract->tenure_months > 0)
                            <div><dt>{{ __('cng.month_count') }}</dt><dd>{{ $contract->tenure_months }}</dd></div>
                            @if ($contract->first_due_date)<div><dt>{{ __('cng.first_kisti') }}</dt><dd class="tabular-nums">{{ $contract->first_due_date->format('d/m/Y') }}</dd></div>@endif
                            <div><dt>{{ __('cng.interest_rate') }}</dt><dd>@if ($contract->interest_mode === InterestMode::Manual || $contract->interest_rate === null){{ __('cng.interest_typed') }}@else{{ $contract->interest_rate }}%, {{ $contract->interest_mode->label() }}@endif</dd></div>
                        @endif
                        @if ($contract->closed_at)<div><dt>{{ __('cng.closed_on') }}</dt><dd class="tabular-nums">{{ $contract->closed_at->format('d/m/Y') }}</dd></div>@endif
                    </dl>
                    <p class="border-t border-line px-4 py-2.5 text-sm break-words text-mute">{{ __('money.written_by', ['name' => $contract->creator->name, 'time' => $contract->created_at->format('d/m/Y H:i')]) }}</p>
                </x-panel>
            </div>
        </x-tab-panel>
        @if ($position['schedule'] !== [])
            <x-tab-panel name="schedule">
                @if ($savedId !== null)
                    <div role="status" class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-brand-pale px-4 py-2 text-brand-dark">
                        <p class="font-semibold">{{ __('settings.saved') }}</p>
                        <x-button variant="plain" :href="route('print.receipts', $savedId)"><x-icon name="print" />{{ __('people.print_receipt') }}</x-button>
                    </div>
                @endif
                <x-panel><x-kisti-table :rows="$history['rows']" :states="$position['schedule']" :can-collect="$contract->status === ContractStatus::Active && Gate::allows('sell')" /></x-panel>
                @foreach (array_reverse($history['earlier']) as $earlier)
                    <details wire:key="earlier-{{ $loop->index }}" class="rounded-lg border border-line bg-white">
                        <summary class="flex min-h-control cursor-pointer items-center px-4 font-medium">{{ __('cng.before_new_dates', ['date' => $earlier['until']->format('d/m/Y')]) }}</summary>
                        <div class="border-t border-line"><x-kisti-table :rows="$earlier['rows']" /></div>
                    </details>
                @endforeach
            </x-tab-panel>
        @endif
        <x-tab-panel name="payments"><x-panel><x-contract-payments :$contract :$payments :$received :covered="$history['payments']" /></x-panel></x-tab-panel>
        <x-tab-panel name="events">
            <x-panel>
                <x-contract-events :$events>
                    <x-slot:oldest>
                        <tr @class(['text-mute line-through' => $contract->isCancelled()])>
                            <td class="whitespace-nowrap text-mute tabular-nums max-sm:hidden">{{ $contract->date->format('d/m/Y') }}</td>
                            <td><span class="font-medium break-words">{{ $contract->entryTitle() }}</span><p class="text-sm text-mute tabular-nums sm:hidden">{{ $contract->date->format('d/m/Y') }}</p></td>
                            <td class="text-mute max-md:hidden">{{ $contract->creator->name }}</td>
                            <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ Money::format($contract->netPrice()) }}</td>
                            <td></td>
                        </tr>
                    </x-slot:oldest>
                </x-contract-events>
            </x-panel>
        </x-tab-panel>
        @can('owner')<x-tab-panel name="changes"><x-entry-history :entry="$contract" :title="__('menu.activity')" /></x-tab-panel>@endcan
    </x-record>
    @if ($isCollecting)
        <x-form-dialog :title="__('cng.collect_title', ['contract' => $contract->contract_no])" submit="saveCollection" close="stop" :button="__('people.check_collection')">
            @php($typed = $form['amounts'][$contract->id] ?? '')
            <div class="flex flex-col gap-4">
                <p class="text-mute">{{ $contract->customer->name }}, {{ __('people.baki') }} <span class="font-semibold whitespace-nowrap text-ink tabular-nums">{{ Money::format($position['due']) }}</span></p>
                <x-kisti-choices :contract-id="$contract->id" :schedule="$position['schedule']" :$typed />
                <x-money-field :name="'form.amounts.'.$contract->id" :label="__('people.received_now')" :hint="__('cng.collect_hint')" wire:model.live.debounce.500ms="form.amounts.{{ $contract->id }}" />
                @error('form.amounts') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
                <x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.to_which_account')" notes way="in" :amounts="'form.amounts.'.$contract->id" />
                <div class="grid gap-4 sm:grid-cols-2">
                    @can('owner')<x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />@else @error('form.date') <p role="alert" class="font-medium text-act-pay">{{ $message }}</p> @enderror @endcan
                    <x-field name="form.note" :label="__('money.note')" maxlength="300" />
                </div>
            </div>
        </x-form-dialog>
    @endif
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
