<div class="flex max-w-4xl flex-col gap-4">
    <x-item-error />
    <x-card class="flex flex-col gap-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <h2 class="text-2xl font-semibold">{{ $contract->contract_no }} <span class="text-base font-normal text-mute">{{ $contract->status->label() }}</span></h2>
                <p class="break-words"><a href="{{ route('people.customers.show', $contract->customer) }}" class="font-medium text-brand-dark hover:underline">{{ $contract->customer->name }}</a>, <a href="tel:{{ $contract->customer->phone }}" class="text-brand-dark hover:underline">{{ $contract->customer->phone }}</a></p>
                <p class="break-words"><a href="{{ route('cng.stock.show', $contract->unit) }}" class="text-brand-dark hover:underline">{{ $contract->unit->name() }}</a>, {{ $contract->unit->chassis_no }} / {{ $contract->unit->engine_no }}</p>
                <p class="text-sm text-mute">{{ $contract->date->format('d/m/Y') }}, {{ __('money.written_by', ['name' => $contract->creator->name, 'time' => $contract->created_at->format('d/m/Y H:i')]) }}</p>
            </div>
            <p class="rounded-xl bg-brand-dark px-5 py-3 text-white">{{ __('people.baki') }}<span class="block text-3xl font-bold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($position['due']) }}</span></p>
        </div>
        @if ($contract->isCancelled())
            <div class="rounded-lg bg-act-pay/10 px-4 py-3">
                <p class="font-semibold text-act-pay">{{ __('money.already_deleted') }}</p>
                @can('owner')<p>{{ __('money.deleted_by', ['name' => $contract->canceller->name, 'time' => $contract->cancelled_at->format('d/m/Y H:i')]) }} {{ __('filters.reason') }}: {{ $contract->cancel_reason }}</p>@endcan
            </div>
        @endif
        <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
            <x-amount :label="__('cng.sale_price')" :value="$contract->sale_price" />
            @unless (App\Support\Money::isZero($contract->discount_amount))<x-amount :label="__('cng.discount')" :value="$contract->discount_amount" />@endunless
            <x-amount :label="__('cng.down_payment')" :value="$contract->down_payment" />
            @if ($contract->tenure_months > 0)
                <x-amount :label="__('cng.interest')" :value="$contract->interest_total" />
                <x-amount :label="__('cng.total_payable')" :value="App\Support\Money::add($contract->principal, $contract->interest_total)" />
            @endif
        </dl>
        @if ($contract->note)<p class="break-words text-mute">{{ __('money.note') }}: {{ $contract->note }}</p>@endif
    </x-card>
    @if ($profit !== null && ! $contract->isCancelled())
        <x-card :title="__('cng.only_owner_sees')">
            <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <x-amount :label="__('cng.total_cost')" :value="$contract->unit_cost" />
                <x-amount :label="__('cng.profit_without_interest')" :value="$profit" @class(['text-act-pay' => str_starts_with($profit, '-')]) />
            </dl>
        </x-card>
    @endif
    @unless ($contract->isCancelled())
        <div class="flex flex-wrap gap-3">
            @if ($contract->status === App\Enums\ContractStatus::Active)
                <x-button :href="route('money.receive', ['customer' => $contract->customer_id])">{{ __('menu.money_receive') }}</x-button>
            @endif
            <x-button variant="plain" :href="route('print.contracts', $contract)">{{ __('common.print') }}</x-button>
            @can('owner')
                @if ($contract->status === App\Enums\ContractStatus::Active)
                    <x-button variant="plain" wire:click="start('settle')">{{ __('cng.settle') }}</x-button>
                    <x-button variant="plain" wire:click="start('waive')">{{ __('enums.adjustment_type.waiver') }}</x-button>
                    <x-button variant="plain" wire:click="start('fee')">{{ __('enums.adjustment_type.charge') }}</x-button>
                    <x-button variant="plain" wire:click="start('dates')">{{ __('enums.item_type.contract_reschedule') }}</x-button>
                @endif
                <x-button variant="plain" :href="route('cng.contracts.edit', $contract)">{{ __('cng.correct_sale') }}</x-button>
                @if ($contract->status !== App\Enums\ContractStatus::Returned)
                    <x-button variant="danger" wire:click="start('return')">{{ __('enums.item_type.contract_return') }}</x-button>
                @endif
            @endcan
        </div>
    @endunless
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
    @if ($events->isNotEmpty())
        <x-card :title="__('cng.after_sale')"><x-contract-events :$events /></x-card>
    @endif
    @if ($position['schedule'] !== [])
        <x-card :title="__('cng.schedule')">
            <ol class="divide-y divide-line">
                @foreach ($position['schedule'] as $row)
                    <li wire:key="kisti-{{ $row['number'] }}" class="grid grid-cols-[2.5rem_1fr_auto] items-center gap-3 py-3">
                        <span class="text-mute tabular-nums">{{ $row['number'] }}</span>
                        <span>{{ Carbon\CarbonImmutable::parse($row['due_date'])->format('d/m/Y') }}
                            <span @class(['block text-sm font-medium', 'text-act-pay' => $row['state'] === App\Enums\KistiState::Overdue, 'text-act-receive' => $row['state'] === App\Enums\KistiState::Paid, 'text-mute' => in_array($row['state'], [App\Enums\KistiState::Due, App\Enums\KistiState::Part], true)])>{{ $row['state']->label() }}</span></span>
                        <span class="text-right font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($row['amount']) }}
                            @if (! App\Support\Money::isZero($row['covered']) && $row['state'] !== App\Enums\KistiState::Paid)<span class="block text-sm font-normal text-mute">{{ __('cng.covered') }} {{ App\Support\Money::format($row['covered']) }}</span>@endif</span>
                    </li>
                @endforeach
            </ol>
        </x-card>
    @endif
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
