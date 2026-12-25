<div class="flex flex-col gap-4">
    <x-item-error />
    <x-card class="flex flex-col gap-3">
        <div class="max-w-xs"><x-field name="month" :label="__('expenses.month')" :options="$months" wire:model.live="month" /></div>
        @if ($recurring->isEmpty())
            <x-empty>{{ __('expenses.no_fixed') }}</x-empty>
        @else
            <ul class="divide-y divide-line">
                @foreach ($recurring as $item)
                    @php($expense = $entered[$item->id] ?? null)
                    <li wire:key="fixed-{{ $item->id }}" class="flex flex-col gap-3 py-3">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-medium break-words">{{ $item->name }}</p>
                                <p class="text-sm break-words text-mute">{{ collect([$item->dueOn($chosen)->format('d/m/Y'), $item->staff?->name])->filter()->join(', ') }}</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-3">
                                <span class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($expense->amount ?? $item->amount) }}</span>
                                @if ($expense)
                                    <a href="{{ route('expenses.edit', $expense) }}" @class(['inline-flex min-h-11 items-center font-semibold underline', 'text-act-receive' => App\Support\Money::isZero($dues[$expense->id]), 'text-act-pay' => ! App\Support\Money::isZero($dues[$expense->id])])>{{ App\Support\Money::isZero($dues[$expense->id]) ? __('expenses.pay_all') : __('expenses.unpaid') }}</a>
                                @elseif ($enteringId !== $item->id)
                                    <x-button wire:click="start({{ $item->id }}, 'all')">{{ __('expenses.dilam') }}</x-button>
                                    <x-button variant="plain" wire:click="start({{ $item->id }}, 'none')">{{ __('expenses.baki_thaklo') }}</x-button>
                                @endif
                            </div>
                        </div>
                        @if ($enteringId === $item->id)
                            <form wire:submit="save" class="flex max-w-3xl flex-col gap-4 rounded-xl border border-line p-4">
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <x-money-field name="form.amount" :label="__('money.amount')" :hint="__('expenses.this_month_only')" wire:model.live.debounce.500ms="form.amount" />
                                    @if ($item->staff_id)<x-money-field name="form.advance_used" :label="__('expenses.advance_used')" wire:model.live.debounce.500ms="form.advance_used" />@endif
                                </div>
                                <x-expense-payment-fields :$form :$toPay :$accounts />
                                <div class="flex gap-3"><x-button type="submit">{{ __('common.save') }}</x-button><x-button variant="plain" wire:click="stop">{{ __('common.cancel') }}</x-button></div>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
    <x-card :title="__('expenses.fixed_list')" class="flex flex-col gap-3">
        <ul class="divide-y divide-line">
            @foreach ($recurring->concat($others) as $item)
                <li wire:key="list-{{ $item->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div class="min-w-0"><p class="font-medium break-words">{{ $item->name }}</p><p class="text-sm text-mute">{{ $item->starts_on->format('m/Y') }} - {{ $item->ends_on?->format('m/Y') }}</p></div>
                    <div class="flex items-center gap-2"><span class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($item->amount) }}</span>
                        <x-button variant="plain" wire:click="edit({{ $item->id }})">{{ __('settings.edit') }}</x-button>
                        <x-button variant="plain" class="text-act-pay" wire:click="askToDelete({{ $item->id }})">{{ __('settings.delete') }}</x-button></div>
                </li>
            @endforeach
        </ul>
        @if ($changingId === null)
            <div><x-button wire:click="add">{{ __('expenses.add_fixed') }}</x-button></div>
        @else
            <form wire:submit="saveFixed" class="flex max-w-3xl flex-col gap-4 rounded-xl border border-line p-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="fixed.name" :label="__('settings.name')" maxlength="80" autocomplete="off" />
                    <x-field name="fixed.expense_category_id" :label="__('expenses.name')" :options="$categories" />
                    <x-money-field name="fixed.amount" :label="__('expenses.monthly_amount')" />
                    <x-field name="fixed.day_of_month" :label="__('expenses.day_of_month')" inputmode="numeric" maxlength="2" autocomplete="off" />
                    <x-field name="fixed.division" :label="__('expenses.for')" :options="$divisions" />
                    @if (count($staff) > 1)<x-field name="fixed.staff_id" :label="__('expenses.salary_of')" :options="$staff" />@endif
                    <x-field name="fixed.starts_on" :label="__('expenses.first_month')" :options="$fixedMonths" />
                    <x-field name="fixed.ends_on" :label="__('expenses.last_month')" :options="['' => __('expenses.no_end')] + $fixedMonths" />
                </div>
                <div class="flex gap-3"><x-button type="submit">{{ __('common.save') }}</x-button><x-button variant="plain" wire:click="stop">{{ __('common.cancel') }}</x-button></div>
            </form>
        @endif
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
