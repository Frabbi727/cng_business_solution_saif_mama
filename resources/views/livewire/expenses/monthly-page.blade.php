<div class="flex flex-col gap-4">
    <x-item-error />
    <x-tabs name="monthly" :tabs="['month' => __('expenses.of_month'), 'list' => [__('expenses.fixed_list'), $recurring->count() + $others->count()]]">
    <x-tab-panel name="month" first>
    <x-panel>
        <x-slot:toolbar><div class="w-full sm:max-w-xs"><x-field name="month" :label="__('expenses.month')" :options="$months" wire:model.live="month" /></div></x-slot:toolbar>
        @if ($recurring->isEmpty())
            <x-empty icon="calendar">{{ __('expenses.no_fixed') }}</x-empty>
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
    </x-panel>
    </x-tab-panel>
    <x-tab-panel name="list">
    <x-panel>
        <x-slot:toolbar><x-button :href="route('expenses.monthly.new')" class="max-sm:w-full sm:ml-auto"><x-icon name="plus" />{{ __('expenses.add_fixed') }}</x-button></x-slot:toolbar>
        @if ($recurring->isEmpty() && $others->isEmpty())
            <x-empty icon="calendar">{{ __('common.no_entries') }}</x-empty>
        @else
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
                            <x-icon-button icon="edit" :href="route('expenses.monthly.edit', $item)" :label="__('settings.edit').' '.$item->name" />
                            <x-icon-button icon="trash" wire:click="askToDelete({{ $item->id }})" :label="__('settings.delete').' '.$item->name" class="hover:text-act-pay" />
                        </div></td>
                    </tr>
                @endforeach
            </x-list-table>
        @endif
    </x-panel>
    </x-tab-panel>
    </x-tabs>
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
    @endif
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
