<div class="flex flex-col gap-4">
    @unless ($report->isAboutNow())<x-filter-bar :$preset :error="$dateError">@if ($accounts)<x-field name="account" :label="__('reports.which_account')" :options="$accounts" wire:model.live="account" />@endif</x-filter-bar>@endunless
    @if ($table)
        @php([$name, $texts, $group] = [$table->rowName(), $table->textColumns(), $table->groupedBy()])
        @php($shown = array_filter(array_keys($table->columns), fn (string $column): bool => in_array($column, ['code', $name, ...$texts], true) || $table->isNumber($column)))
        <x-panel :$rows>
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3">
                <p class="min-w-0 flex-1 basis-64 text-sm text-mute">{{ $table->hint }}</p>
                <x-report-links :$report :$from :$to :account="$accounts ? $account : ''" />
            </div>
            @if ($rows->isEmpty())
                <x-empty icon="reports">{{ __('filters.no_rows') }}</x-empty>
            @else
                <x-list-table>
                    <x-slot:head>
                        @foreach ($shown as $column)
                            <th scope="col" @class(['text-right' => $table->isNumber($column), 'max-lg:hidden' => in_array($column, $texts, true), 'max-sm:hidden' => $column === 'average'])>{{ $table->columns[$column]['label'] }}</th>
                        @endforeach
                    </x-slot:head>
                    @php($above = null)
                    @foreach ($rows as $row)
                        @php($details = $table->details($row))
                        @php($repeats = isset($row['entry'], $above['entry']) && $row['entry'] === $above['entry'])
                        @if ($group && $row[$group] !== ($above[$group] ?? null))
                            <tr data-group wire:key="group-{{ $row[$group] }}" class="bg-page font-semibold">
                                @foreach ($shown as $column)
                                    <td @class(['text-right whitespace-nowrap tabular-nums' => $table->isNumber($column), 'max-lg:hidden' => in_array($column, $texts, true), 'max-sm:hidden' => $column === 'average'])>{{ $column === $name ? $row[$group] : ($table->isNumber($column) ? $table->show($column, $table->groupTotal($row[$group], $column)) : '') }}</td>
                                @endforeach
                            </tr>
                        @endif
                        <tr wire:key="row-{{ $rows->firstItem() + $loop->index }}" @if ($repeats) data-repeats @endif>
                            @foreach ($shown as $column)
                                @if ($column === $name)
                                    <td class="sm:min-w-36">
                                        @if ($row['url'] ?? null)<a href="{{ $row['url'] }}" class="font-medium break-words text-brand-dark hover:underline">{{ $row[$name] }}</a>@else<span class="font-medium break-words">{{ $row[$name] }}</span>@endif
                                        @if ($row['low'] ?? null)<x-badge tone="bad" class="ml-2">{{ $row['low'] }}</x-badge>@endif
                                        @if ($details !== '')<p @class(['text-sm break-words text-mute', 'lg:hidden' => $texts !== []])>{{ $details }}</p>@endif
                                    </td>
                                @elseif ($table->isNumber($column))
                                    <td @class(['text-right whitespace-nowrap tabular-nums', 'max-sm:hidden' => $column === 'average'])>{{ $table->show($column, $row[$column] ?? null) }}@if ($table->columns[$column]['type'] === 'quantity' && ($row['unit'] ?? null)) <span class="text-mute">{{ $row['unit'] }}</span>@endif</td>
                                @else
                                    <td @class(['text-mute tabular-nums', 'max-lg:hidden' => in_array($column, $texts, true), 'max-sm:hidden' => $column === 'average'])>{{ $repeats ? '' : $table->show($column, $row[$column] ?? null) }}</td>
                                @endif
                            @endforeach
                        </tr>
                        @php($above = $row)
                    @endforeach
                    @if ($table->totals)
                        <x-slot:foot>
                            @foreach ($shown as $column)
                                @if ($column === $name)<th scope="row">{{ __('parts.total') }}</th>@else<td @class(['text-right whitespace-nowrap tabular-nums' => $table->isNumber($column), 'max-lg:hidden' => in_array($column, $texts, true), 'max-sm:hidden' => $column === 'average'])>{{ $table->isNumber($column) ? $table->show($column, $table->totals[$column] ?? null) : '' }}</td>@endif
                            @endforeach
                        </x-slot:foot>
                    @endif
                </x-list-table>
            @endif
        </x-panel>
    @endif
</div>
