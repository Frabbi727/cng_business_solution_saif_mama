<div class="flex flex-col gap-4">
    @unless ($report->isAboutNow())<x-filter-bar :$preset :error="$dateError" />@endunless
    @if ($table)
        <x-card>
            <div class="mb-3 flex flex-wrap items-end justify-between gap-4">
                <dl class="flex flex-wrap gap-x-8 gap-y-3">
                    @foreach ($table->totals as $column => $total)
                        <x-amount :label="$table->columns[$column]['label']" :value="$total" class="text-xl" />
                    @endforeach
                </dl>
                <x-report-links :$report :$from :$to />
            </div>
            @if ($table->hint)<p class="mb-3 text-sm text-mute">{{ $table->hint }}</p>@endif
            @if ($rows->isEmpty())
                <x-empty>{{ __('filters.no_rows') }}</x-empty>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($rows as $row)
                        @php($name = array_key_first($table->columns))
                        <li wire:key="row-{{ $rows->firstItem() + $loop->index }}" class="flex flex-col gap-2 py-3 lg:flex-row lg:items-center lg:justify-between lg:gap-6">
                            <div class="min-w-0">
                                @if ($row['url'] ?? null)<a href="{{ $row['url'] }}" class="font-medium break-words text-brand-dark underline">{{ $row[$name] }}</a>@else<p class="font-medium break-words">{{ $row[$name] }}</p>@endif
                                <p class="text-sm break-words text-mute">{{ collect($table->columns)->keys()->skip(1)->reject(fn ($column) => $table->isNumber($column))->map(fn ($column) => $table->show($column, $row[$column] ?? null))->filter()->join(', ') }}</p>
                            </div>
                            <dl class="flex flex-wrap gap-x-6 gap-y-1 lg:justify-end lg:text-right">
                                @foreach ($table->columns as $column => $about)
                                    @if ($table->isNumber($column) && ($row[$column] ?? null) !== null)
                                        <div><dt class="text-sm text-mute">{{ $about['label'] }}</dt><dd class="font-semibold whitespace-nowrap tabular-nums">{{ $table->show($column, $row[$column]) }}</dd></div>
                                    @endif
                                @endforeach
                            </dl>
                        </li>
                    @endforeach
                </ul>
            @endif
            {{ $rows->links('components.pagination') }}
        </x-card>
    @endif
</div>
