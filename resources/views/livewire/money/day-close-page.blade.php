@use('App\Support\Money')
<div class="flex flex-col gap-4">
    <x-item-error />
    <x-tabs name="day-close" :tabs="['close' => __('money.close_day'), 'earlier' => __('money.earlier_closes')]">
        <x-tab-panel name="close" first>
            <form wire:submit="close" class="overflow-hidden rounded-lg border border-line bg-white">
                <div class="border-b border-line p-4"><x-field name="form.date" type="date" :label="__('money.which_day')" max="{{ today()->toDateString() }}" wire:model.live="form.date" class="sm:max-w-xs" /></div>
                @if ($problem)
                    <div role="status" class="flex flex-wrap items-center justify-between gap-3 px-4 py-6">
                        <p class="flex items-center gap-2 font-medium"><x-icon name="calendar" class="text-mute" />{{ $problem }}</p>
                        <x-button variant="plain" x-on:click="tab = 'earlier'">{{ __('money.earlier_closes') }}</x-button>
                    </div>
                @else
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 border-b border-line px-4 py-3 sm:grid-cols-[repeat(auto-fit,minmax(9rem,1fr))]">
                        <x-figure :label="__('money.statement_opening')" :value="Money::format($totals['opening'])" />
                        <x-figure :label="__('money.received_that_day')" :value="Money::isZero($totals['received']) ? Money::format('0') : '+'.Money::format($totals['received'])" :tone="Money::isZero($totals['received']) ? '' : 'good'" />
                        <x-figure :label="__('money.paid_that_day')" :value="Money::isZero($totals['paid']) ? Money::format('0') : '−'.Money::format($totals['paid'])" :tone="Money::isZero($totals['paid']) ? '' : 'bad'" />
                        <x-figure :label="__('money.should_have')" :value="Money::format($totals['closing'])" />
                        @unless (Money::isZero($totals['moved']))<x-figure :label="__('money.moved_that_day')" :value="Money::format($totals['moved'])" />@endunless
                    </dl>
                    <x-list-table>
                        <x-slot:head>
                            <th scope="col">{{ __('money.account') }}</th>
                            <th scope="col" class="text-right max-lg:hidden">{{ __('money.statement_opening') }}</th>
                            <th scope="col" class="text-right max-lg:hidden">{{ __('money.statement_in') }}</th>
                            <th scope="col" class="text-right max-lg:hidden">{{ __('money.statement_out') }}</th>
                            <th scope="col" class="text-right max-sm:hidden">{{ __('money.should_have') }}</th>
                            <th scope="col">{{ __('money.counted') }}</th>
                            <th scope="col" class="max-sm:hidden">{{ __('money.difference') }}</th>
                        </x-slot:head>
                        @foreach ($accounts as $row)
                            @php($tone = $row['difference'] === null ? null : ['bad', 'good', 'warn'][Money::compare($row['difference'], '0') + 1])
                            <tr wire:key="count-{{ $row['account']->id }}">
                                <td>
                                    <p class="font-medium break-words">{{ $row['account']->name }}</p>
                                    @unless ($row['mustCount'])<p class="text-sm text-mute">{{ __('money.counted_optional') }}</p>@endunless
                                    <p class="text-sm text-mute tabular-nums lg:hidden">{{ __('money.statement_in') }} {{ Money::format($row['in']) }}, {{ __('money.statement_out') }} {{ Money::format($row['out']) }}</p>
                                    <p class="text-sm font-medium tabular-nums sm:hidden">{{ __('money.should_have') }} {{ Money::format($row['closing']) }}</p>
                                </td>
                                @foreach (['opening', 'in', 'out'] as $part)<td class="text-right whitespace-nowrap text-mute tabular-nums max-lg:hidden">{{ Money::format($row[$part]) }}</td>@endforeach
                                <td class="text-right font-semibold whitespace-nowrap tabular-nums max-sm:hidden">{{ Money::format($row['closing']) }}</td>
                                <td class="w-56 max-sm:w-40 [&_label]:sr-only">
                                    <x-money-field name="form.counts.{{ $row['account']->id }}" :label="$row['account']->name.': '.($row['mustCount'] ? __('money.counted') : __('money.counted_optional'))" wire:model.live.debounce.500ms="form.counts.{{ $row['account']->id }}" />
                                    @if ($tone)<x-badge :$tone class="mt-1 tabular-nums sm:hidden">{{ App\Models\DayCloseCount::inWords($row['difference']) }}</x-badge>@endif
                                </td>
                                <td class="w-40 max-sm:hidden" aria-live="polite">@if ($tone)<x-badge :$tone class="tabular-nums">{{ App\Models\DayCloseCount::inWords($row['difference']) }}</x-badge>@endif</td>
                            </tr>
                        @endforeach
                    </x-list-table>
                    <div class="flex justify-end border-t border-line bg-page/60 px-4 py-3"><x-button type="submit" class="max-sm:w-full"><x-icon name="check" class="size-4.5" />{{ __('money.check_and_close') }}</x-button></div>
                @endif
            </form>
            @if ($day)
                <x-panel :title="__('money.what_happened_that_day').', '.$day->format('d/m/Y')">
                    @if ($movements->isEmpty())
                        <x-empty icon="money">{{ __('money.nothing_that_day') }}</x-empty>
                    @else
                        <x-list-table>
                            <x-slot:head>
                                <th scope="col">{{ __('common.entry') }}</th>
                                <th scope="col" class="max-sm:hidden">{{ __('money.account') }}</th>
                                <th scope="col" class="text-right">{{ __('money.statement_in') }}</th>
                                <th scope="col" class="text-right">{{ __('money.statement_out') }}</th>
                            </x-slot:head>
                            @foreach ($movements as $line)
                                @php($isTransfer = in_array($line->id, $transferLines, true))
                                <tr wire:key="movement-{{ $line->id }}">
                                    <td><p class="font-medium break-words">{{ $line->entry->source->entryTitle() }}</p><p class="text-sm break-words text-mute">{{ $line->entry->source->entryDetail() }}</p><p class="text-sm text-mute sm:hidden">{{ $line->account->name }}</p></td>
                                    <td class="break-words text-mute max-sm:hidden">{{ $line->account->name }}</td>
                                    <td @class(['text-right font-semibold whitespace-nowrap tabular-nums', $isTransfer ? 'text-mute' : 'text-brand-dark'])>@unless (Money::isZero($line->debit)){{ Money::format($line->debit) }}@endunless</td>
                                    <td @class(['text-right font-semibold whitespace-nowrap tabular-nums', $isTransfer ? 'text-mute' : 'text-act-pay'])>@unless (Money::isZero($line->credit)){{ Money::format($line->credit) }}@endunless</td>
                                </tr>
                            @endforeach
                        </x-list-table>
                    @endif
                </x-panel>
            @endif
        </x-tab-panel>
        <x-tab-panel name="earlier">
            <x-filter-bar :$preset :error="$dateError" />
            <x-panel :rows="$closes">
                @if ($closes->isEmpty())
                    <x-empty icon="calendar">{{ __('filters.no_rows') }}</x-empty>
                @else
                    <x-list-table>
                        <x-slot:head>
                            <th scope="col">{{ __('money.date') }}</th>
                            <th scope="col">{{ __('money.counted') }}</th>
                            <th scope="col" class="max-md:hidden">{{ __('common.by') }}</th>
                            <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
                        </x-slot:head>
                        @foreach ($closes as $close)
                            <tr wire:key="close-{{ $close->id }}">
                                <td class="whitespace-nowrap">
                                    <p @class(['font-medium tabular-nums', 'text-mute line-through' => $close->reopened_at])>{{ $close->date->format('d/m/Y') }}</p>
                                    @if ($close->reopened_at)<x-badge tone="warn">{{ __('money.reopened') }}</x-badge>@elseif ($close->corrected_at)<x-badge>{{ __('money.corrected_later') }}</x-badge>@endif
                                </td>
                                <td>@foreach ($close->counts as $count)<div class="flex flex-wrap items-center gap-x-3 gap-y-0.5 py-0.5"><p class="tabular-nums"><span class="font-medium">{{ $count->moneyAccount->name }}</span> <span class="font-semibold whitespace-nowrap">{{ Money::format($count->counted) }}</span> <span class="text-sm text-mute">{{ __('money.should_have') }} {{ Money::format($count->expected) }}</span></p><x-badge :tone="['bad', 'good', 'warn'][Money::compare($count->difference, '0') + 1]" class="tabular-nums">{{ $count::inWords($count->difference) }}</x-badge></div>@endforeach</td>
                                <td class="text-mute max-md:hidden">{{ $close->closer->name }}<span class="block text-sm tabular-nums">{{ $close->closed_at->format('d/m/Y H:i') }}</span></td>
                                <x-row-actions>@if ($close->id === $latestId)<x-icon-button icon="undo" wire:click="askToReopen({{ $close->id }})" :label="__('money.reopen_day')" />@endif</x-row-actions>
                            </tr>
                        @endforeach
                    </x-list-table>
                @endif
            </x-panel>
        </x-tab-panel>
    </x-tabs>
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
