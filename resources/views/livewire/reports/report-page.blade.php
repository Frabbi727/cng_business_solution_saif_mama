<div class="flex flex-col gap-4">
    @unless ($report->isAboutNow())<x-filter-bar :$preset :error="$dateError" />@endunless
    @if ($table)
        @php($name = $table->rowName())
        <section class="overflow-hidden rounded-lg border border-line bg-white">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3">
                <p class="min-w-0 flex-1 basis-64 text-sm text-mute">{{ $table->hint }}</p>
                <x-report-links :$report :$from :$to />
            </div>
            @if ($rows->isEmpty())
                <x-empty class="p-4">{{ __('filters.no_rows') }}</x-empty>
            @else
                <x-list-table>
                    <x-slot:head>
                        @isset($table->columns['code'])<th scope="col">{{ $table->columns['code']['label'] }}</th>@endisset
                        <th scope="col">{{ $table->columns[$name]['label'] }}</th>
                        @foreach ($table->columns as $column => $about)
                            @if ($table->isNumber($column))<th scope="col" class="text-right">{{ $about['label'] }}</th>@endif
                        @endforeach
                    </x-slot:head>
                    @foreach ($rows as $row)
                        @php($details = $table->details($row))
                        <tr wire:key="row-{{ $rows->firstItem() + $loop->index }}">
                            @isset($table->columns['code'])<td class="text-mute tabular-nums">{{ $row['code'] }}</td>@endisset
                            <td class="min-w-36">
                                @if ($row['url'] ?? null)<a href="{{ $row['url'] }}" class="font-medium break-words text-brand-dark hover:underline">{{ $row[$name] }}</a>@else<p class="font-medium break-words">{{ $row[$name] }}</p>@endif
                                @if ($details !== '')<p class="text-sm break-words text-mute">{{ $details }}</p>@endif
                            </td>
                            @foreach ($table->columns as $column => $about)
                                @if ($table->isNumber($column))<td class="text-right whitespace-nowrap tabular-nums">{{ $table->show($column, $row[$column] ?? null) }}</td>@endif
                            @endforeach
                        </tr>
                    @endforeach
                    @if ($table->totals)
                        <x-slot:foot>
                            <th scope="row" @if (isset($table->columns['code'])) colspan="2" @endif>{{ __('parts.total') }}</th>
                            @foreach ($table->columns as $column => $about)
                                @if ($table->isNumber($column))<td class="text-right whitespace-nowrap tabular-nums">{{ $table->show($column, $table->totals[$column] ?? null) }}</td>@endif
                            @endforeach
                        </x-slot:foot>
                    @endif
                </x-list-table>
                <div class="border-t border-line px-4 pb-4">{{ $rows->links('components.pagination') }}</div>
            @endif
        </section>
    @endif
</div>
