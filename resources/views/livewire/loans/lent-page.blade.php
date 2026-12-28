@use('App\Support\Money')
<div class="flex flex-col gap-4">
    <x-figures>
        <x-figure :label="__('loans.still_out')" :value="Money::format($totals['left'])" />
        <x-figure :label="__('loans.overdue')" :value="Money::format($totals['overdue'])" :tone="Money::isZero($totals['overdue']) ? '' : 'bad'" />
        <x-figure :label="__('loans.total_lent')" :value="Money::format($totals['lent'])" />
        <x-figure :label="__('loans.came_back')" :value="Money::format($totals['back'])" />
        @unless (Money::isZero($totals['waived']))<x-figure :label="__('loans.waived')" :value="Money::format($totals['waived'])" />@endunless
        <x-figure :label="__('loans.interest_received')" :value="Money::format($totals['interest'])" />
    </x-figures>
    <x-panel :$rows>
        <x-slot:toolbar>
            <x-search-field :label="__('loans.search_borrower')" />
            <div class="flex gap-2 max-sm:w-full max-sm:*:flex-1 sm:ml-auto">
                <x-button variant="plain" :href="route('loans.lent.receive')"><x-icon name="in" />{{ __('loans.money_back') }}</x-button>
                <x-button :href="route('loans.lent.new')"><x-icon name="plus" />{{ __('loans.lend') }}</x-button>
            </div>
        </x-slot:toolbar>
        @if ($rows->isEmpty())
            <x-empty icon="loans">{{ $search === '' ? __('loans.nothing_lent') : __('filters.no_rows') }}</x-empty>
        @else
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('loans.borrower') }}</th>
                    <th scope="col" class="max-sm:hidden">{{ __('loans.due_back') }}</th>
                    <th scope="col" class="text-right max-lg:hidden">{{ __('loans.total_lent') }}</th>
                    <th scope="col" class="text-right max-lg:hidden">{{ __('loans.came_back') }}</th>
                    <th scope="col" class="text-right">{{ __('loans.still_out') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </x-slot:head>
                @foreach ($rows as ['borrower' => $borrower, 'open' => $open, 'totals' => $own, 'due' => $due, 'state' => $state])
                    @php($when = $due?->format('d/m/Y') ?? ($open > 0 ? __('loans.no_date') : ''))
                    <tr wire:key="borrower-{{ $borrower->id }}">
                        <td>
                            <a href="{{ route('loans.lent.borrowers.show', $borrower) }}" class="font-medium break-words text-brand-dark hover:underline">{{ $borrower->name }}</a>
                            @if ($state && $state !== App\Enums\LendingState::Out)<x-badge :tone="$state->tone()" class="ml-1">{{ $state->label() }}</x-badge>@endif
                            <p class="text-sm text-mute tabular-nums">{{ $borrower->phone }}</p>
                            @if ($when !== '')<p class="text-sm text-mute tabular-nums sm:hidden">{{ __('loans.due_back') }}: {{ $when }}</p>@endif
                        </td>
                        <td class="whitespace-nowrap text-mute tabular-nums max-sm:hidden">{{ $when }}</td>
                        <td class="text-right whitespace-nowrap tabular-nums max-lg:hidden">{{ Money::format($own['lent']) }}</td>
                        <td class="text-right whitespace-nowrap tabular-nums max-lg:hidden">{{ Money::format($own['back']) }}</td>
                        <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ Money::format($own['left']) }}</td>
                        <x-row-actions>
                            @if ($open > 0)<x-icon-button icon="in" :href="route('loans.lent.receive', ['borrower' => $borrower->id])" :label="__('loans.money_back').': '.$borrower->name" />@endif
                            <x-icon-button icon="eye" :href="route('loans.lent.borrowers.show', $borrower)" :label="__('common.view').' '.$borrower->name" class="max-sm:hidden" />
                        </x-row-actions>
                    </tr>
                @endforeach
            </x-list-table>
        @endif
    </x-panel>
</div>
