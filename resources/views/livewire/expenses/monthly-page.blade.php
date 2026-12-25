<div class="flex flex-col gap-4">
    <x-item-error />
    <div class="w-full sm:max-w-xs"><x-field name="month" :label="__('expenses.month')" :options="$months" wire:model.live="month" /></div>
    <section class="overflow-hidden rounded-lg border border-line bg-white">
        @if ($recurring->isEmpty())
            <x-empty class="p-4">{{ __('expenses.no_fixed') }}</x-empty>
        @else
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('settings.name') }}</th>
                    <th scope="col" class="max-sm:hidden">{{ __('money.date') }}</th>
                    <th scope="col" class="text-right max-sm:hidden">{{ __('money.amount') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </x-slot:head>
                @foreach ($recurring as $item)
                    @php($expense = $entered[$item->id] ?? null)
                    <tr wire:key="fixed-{{ $item->id }}">
                        <td>
                            <p class="font-medium break-words">{{ $item->name }}</p>
                            @if ($item->staff)<p class="text-sm break-words text-mute">{{ $item->staff->name }}</p>@endif
                            <p class="text-sm text-mute tabular-nums sm:hidden">{{ App\Support\Money::format($expense->amount ?? $item->amount) }}</p>
                        </td>
                        <td class="whitespace-nowrap tabular-nums max-sm:hidden">{{ $item->dueOn($chosen)->format('d/m/Y') }}</td>
                        <td class="text-right font-semibold whitespace-nowrap tabular-nums max-sm:hidden">{{ App\Support\Money::format($expense->amount ?? $item->amount) }}</td>
                        <td class="w-px"><div class="flex flex-wrap items-center justify-end gap-2 sm:flex-nowrap">
                            @if ($expense)
                                <a href="{{ route('expenses.edit', $expense) }}" @class(['inline-flex min-h-control items-center font-semibold hover:underline', 'text-act-receive' => App\Support\Money::isZero($dues[$expense->id]), 'text-act-pay' => ! App\Support\Money::isZero($dues[$expense->id])])>{{ App\Support\Money::isZero($dues[$expense->id]) ? __('expenses.pay_all') : __('expenses.unpaid') }}</a>
                            @else
                                <x-button class="whitespace-nowrap" wire:click="start({{ $item->id }}, 'all')">{{ __('expenses.dilam') }}</x-button>
                                <x-button variant="plain" class="whitespace-nowrap" wire:click="start({{ $item->id }}, 'none')">{{ __('expenses.baki_thaklo') }}</x-button>
                            @endif
                        </div></td>
                    </tr>
                @endforeach
            </x-list-table>
        @endif
    </section>
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <h2 class="font-semibold">{{ __('expenses.fixed_list') }}</h2>
        <x-button wire:click="add" class="max-sm:w-full"><x-icon name="plus" />{{ __('expenses.add_fixed') }}</x-button>
    </div>
    @if ($recurring->isNotEmpty() || $others->isNotEmpty())
        <section class="overflow-hidden rounded-lg border border-line bg-white">
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('settings.name') }}</th>
                    <th scope="col" class="max-sm:hidden">{{ __('expenses.first_month') }}</th>
                    <th scope="col" class="max-sm:hidden">{{ __('expenses.last_month') }}</th>
                    <th scope="col" class="text-right">{{ __('expenses.monthly_amount') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </x-slot:head>
                @foreach ($recurring->concat($others) as $item)
                    <tr wire:key="list-{{ $item->id }}">
                        <td class="font-medium break-words">{{ $item->name }}</td>
                        <td class="tabular-nums max-sm:hidden">{{ $item->starts_on->format('m/Y') }}</td>
                        <td class="tabular-nums max-sm:hidden">{{ $item->ends_on?->format('m/Y') ?? __('expenses.no_end') }}</td>
                        <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($item->amount) }}</td>
                        <td class="w-px"><div class="flex justify-end">
                            <x-icon-button icon="edit" wire:click="edit({{ $item->id }})" :label="__('settings.edit').' '.$item->name" />
                            <x-icon-button icon="trash" wire:click="askToDelete({{ $item->id }})" :label="__('settings.delete').' '.$item->name" class="hover:text-act-pay" />
                        </div></td>
                    </tr>
                @endforeach
            </x-list-table>
        </section>
    @endif
    @if ($entering)
        <x-form-dialog :title="$entering->name.', '.$chosen->format('m/Y')" close="stop">
            <div class="flex flex-col gap-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-money-field name="form.amount" :label="__('money.amount')" :hint="__('expenses.this_month_only')" wire:model.live.debounce.500ms="form.amount" />
                    @if ($entering->staff_id)<x-money-field name="form.advance_used" :label="__('expenses.advance_used')" wire:model.live.debounce.500ms="form.advance_used" />@endif
                </div>
                <x-expense-payment-fields :$form :$toPay :$accounts />
            </div>
        </x-form-dialog>
    @elseif ($changingId !== null)
        <x-form-dialog :title="$changingId === 0 ? __('expenses.add_fixed') : __('settings.edit').': '.$changing?->name" submit="saveFixed" close="stop">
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
        </x-form-dialog>
    @endif
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
