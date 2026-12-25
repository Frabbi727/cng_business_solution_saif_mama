@use('App\Support\Money')
<div class="flex flex-col gap-4">
    <x-filter-bar :$preset :error="$dateError" />
    @if ($statement)
        <x-figures>
            <x-figure :label="__('money.statement_opening')" :value="Money::format($statement['opening'])" />
            <x-figure :label="__('money.statement_in')" :value="Money::format($statement['in'])" tone="good" />
            <x-figure :label="__('money.statement_out')" :value="Money::format($statement['out'])" tone="bad" />
            <x-figure :label="__('money.statement_closing')" :value="Money::format($statement['closing'])" />
        </x-figures>
        <x-panel :$rows>
            @if ($rows->isEmpty())
                <x-empty icon="money">{{ __('filters.no_rows') }}</x-empty>
            @else
                <x-list-table>
                    <x-slot:head>
                        <th scope="col" class="max-sm:hidden">{{ __('money.date') }}</th>
                        <th scope="col">{{ __('common.entry') }}</th>
                        <th scope="col" class="text-right">{{ __('money.statement_in') }}</th>
                        <th scope="col" class="text-right">{{ __('money.statement_out') }}</th>
                        <th scope="col" class="text-right max-sm:hidden">{{ __('money.balance') }}</th>
                    </x-slot:head>
                    @foreach ($rows as $row)
                        <tr wire:key="line-{{ $row->id }}">
                            <td class="whitespace-nowrap text-mute tabular-nums max-sm:hidden">{{ $row->date->format('d/m/Y') }}</td>
                            <td>
                                <p class="font-medium break-words">{{ $row->entry->source->entryTitle() }}</p>
                                @if ($detail = $row->entry->source->entryDetail())<p class="text-sm break-words text-mute">{{ $detail }}</p>@endif
                                <p class="text-sm text-mute tabular-nums sm:hidden">{{ $row->date->format('d/m/Y') }}</p>
                            </td>
                            <td class="text-right whitespace-nowrap text-brand-dark tabular-nums">@unless (Money::isZero($row->debit)){{ Money::format($row->debit) }}@endunless</td>
                            <td class="text-right whitespace-nowrap text-act-pay tabular-nums">@unless (Money::isZero($row->credit)){{ Money::format($row->credit) }}@endunless</td>
                            <td class="text-right font-semibold whitespace-nowrap tabular-nums max-sm:hidden">{{ Money::format($row->balance) }}</td>
                        </tr>
                    @endforeach
                </x-list-table>
            @endif
        </x-panel>
    @endif
</div>
