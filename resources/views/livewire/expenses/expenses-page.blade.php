<div class="flex flex-col gap-4">
    <x-filter-bar :$preset :error="$dateError">
        <x-field name="categoryId" :label="__('expenses.name')" :options="$categories" wire:model.live="categoryId" />
        <x-field name="division" :label="__('expenses.for')" :options="$divisions" wire:model.live="division" />
    </x-filter-bar>
    <x-panel :rows="$expenses">
        <x-slot:toolbar>
            <dl class="flex items-baseline gap-2"><dt class="text-mute">{{ __('expenses.total') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ App\Support\Money::format($total) }}</dd></dl>
            <x-button :href="route('expenses.new')" class="max-sm:w-full sm:ml-auto"><x-icon name="plus" />{{ __('menu.expenses_new') }}</x-button>
        </x-slot:toolbar>
        @if ($expenses->isEmpty())
            <x-empty icon="expenses">{{ __('filters.no_rows') }}</x-empty>
        @else
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('expenses.name') }}</th>
                    <th scope="col" class="max-md:hidden">{{ __('money.date') }}</th>
                    <th scope="col" class="max-md:hidden">{{ __('expenses.for') }}</th>
                    <th scope="col" class="text-right">{{ __('money.amount') }}</th>
                    <th scope="col" class="text-right max-sm:hidden">{{ __('expenses.unpaid') }}</th>
                    <th scope="col" class="max-sm:hidden"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </x-slot:head>
                @foreach ($expenses as $expense)
                    @php($isPaid = App\Support\Money::isZero($dues[$expense->id]))
                    <tr wire:key="expense-{{ $expense->id }}">
                        <td>
                            <a href="{{ route('expenses.edit', $expense) }}" class="font-medium break-words text-brand-dark hover:underline">{{ $expense->entryTitle() }}</a>
                            <p class="text-sm break-words text-mute">{{ $expense->entryDetail() }}</p>
                        </td>
                        <td class="whitespace-nowrap tabular-nums max-md:hidden">{{ $expense->date->format('d/m/Y') }}</td>
                        <td class="text-mute max-md:hidden">{{ $expense->division->label() }}</td>
                        <td class="text-right whitespace-nowrap tabular-nums">
                            <span class="font-semibold">{{ App\Support\Money::format($expense->amount) }}</span>
                            @unless ($isPaid)<p class="text-sm text-act-pay sm:hidden">{{ __('expenses.unpaid') }} {{ App\Support\Money::format($dues[$expense->id]) }}</p>@endunless
                        </td>
                        <td class="text-right font-semibold whitespace-nowrap text-act-pay tabular-nums max-sm:hidden">@unless ($isPaid){{ App\Support\Money::format($dues[$expense->id]) }}@endunless</td>
                        <td class="w-px py-1! max-sm:hidden"><div class="flex justify-end"><x-icon-button icon="edit" :href="route('expenses.edit', $expense)" :label="__('settings.edit').' '.$expense->entryTitle()" /></div></td>
                    </tr>
                @endforeach
            </x-list-table>
        @endif
    </x-panel>
</div>
