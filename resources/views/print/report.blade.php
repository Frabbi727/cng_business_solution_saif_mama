<x-layouts.print :title="$report->label()" :heading="$report->label()" :back="route('reports.'.$report->value)">
    <p>{{ $report->isAboutNow() ? today()->format('d/m/Y') : $from->format('d/m/Y').' - '.$to->format('d/m/Y') }}</p>
    @if ($table->hint)<p class="text-sm">{{ $table->hint }}</p>@endif
    @if ($table->isTooLongToPrint())
        <p class="font-semibold">{{ __('reports.too_long', ['most' => number_format($table::MOST_PRINTED)]) }}</p>
    @else
        <div class="overflow-x-auto print:overflow-visible">
            <table class="w-full text-left text-sm print:text-xs">
                <thead><tr class="border-b-2 border-ink">
                    @foreach ($table->columns as $column => $about)<th scope="col" @class(['px-1 py-2 align-bottom first:pl-0 last:pr-0', 'text-right' => $table->isNumber($column)])>{{ $about['label'] }}</th>@endforeach
                </tr></thead>
                <tbody>
                    @foreach ($table->all() as $row)
                        <tr class="break-inside-avoid border-b border-line">
                            @foreach ($table->columns as $column => $about)<td @class(['px-1 py-1.5 align-top first:pl-0 last:pr-0', 'text-right whitespace-nowrap tabular-nums' => $table->isNumber($column), 'break-words' => ! $table->isNumber($column)])>{{ $table->show($column, $row[$column] ?? null) }}</td>@endforeach
                        </tr>
                    @endforeach
                    @if ($table->totals)
                        <tr class="border-t-2 border-ink font-bold">
                            @foreach ($table->columns as $column => $about)<td @class(['px-1 py-2 first:pl-0 last:pr-0', 'text-right whitespace-nowrap tabular-nums' => $table->isNumber($column)])>{{ $loop->first ? __('parts.total') : $table->show($column, $table->totals[$column] ?? null) }}</td>@endforeach
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.print>
