<div class="flex flex-col gap-4">
    <x-item-error />
    <section class="overflow-hidden rounded-lg border border-line bg-white">
        <dl class="flex items-baseline gap-2 border-b border-line px-4 py-3"><dt class="text-sm text-mute">{{ __('expenses.total_unpaid') }}</dt><dd class="font-semibold tabular-nums">{{ App\Support\Money::format($total) }}</dd></dl>
        @if ($expenses->isEmpty())
            <x-empty class="p-4">{{ __('filters.no_rows') }}</x-empty>
        @else
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('expenses.name') }}</th>
                    <th scope="col" class="max-sm:hidden">{{ __('money.date') }}</th>
                    <th scope="col" class="text-right">{{ __('expenses.unpaid') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </x-slot:head>
                @foreach ($expenses as $expense)
                    <tr wire:key="unpaid-{{ $expense->id }}">
                        <td>
                            <a href="{{ route('expenses.edit', $expense) }}" class="font-medium break-words text-brand-dark hover:underline">{{ $expense->entryTitle() }}</a>
                            <p class="text-sm break-words text-mute">{{ $expense->entryDetail() }}</p>
                        </td>
                        <td class="whitespace-nowrap tabular-nums max-sm:hidden">{{ $expense->date->format('d/m/Y') }}</td>
                        <td class="text-right font-semibold whitespace-nowrap text-act-pay tabular-nums">{{ App\Support\Money::format($dues[$expense->id]) }}</td>
                        <td class="w-px"><x-button wire:click="start({{ $expense->id }})" :aria-label="__('expenses.pay').' '.$expense->entryTitle()">{{ __('expenses.pay') }}</x-button></td>
                    </tr>
                @endforeach
            </x-list-table>
            <div class="border-t border-line px-4 pb-4">{{ $expenses->links('components.pagination') }}</div>
        @endif
    </section>
    @if ($paying)
        <x-form-dialog :title="$paying->entryTitle().', '.$paying->period->format('m/Y')" close="stop" :button="__('expenses.pay')">
            <div class="flex flex-col gap-4"><x-payment-out-fields :$form :$accounts /></div>
        </x-form-dialog>
    @endif
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
