{{-- Columns over days or months, stacked when there is more than one series. Pointing at a column or tapping it shows its figures above. --}}
@props(['title', 'series', 'rows', 'empty'])
@use('App\Support\Money')
@php
    $colours = ['cng' => 'bg-act-receive', 'parts' => 'bg-act-sell', 'profit' => 'bg-brand'];
    $sums = array_map(fn (array $row): string => Money::sum($row['values']), $rows);
    $highest = max(0, ...array_map(floatval(...), $sums));
    $lowest = min(0, ...array_map(floatval(...), $sums));

    // The next round number, so the top line is easy to read.
    $round = function (float $value): float {
        if ($value <= 0) {
            return 0;
        }

        $step = 10 ** floor(log10($value));

        return collect([1, 2, 3, 4, 5, 6, 8, 10])->first(fn (int $times): bool => $times * $step >= $value) * $step;
    };
    [$top, $bottom] = [$round($highest), $round(-$lowest)];
    $range = $top + $bottom;
    $every = count($rows) > 12 ? 5 : 1;
    $readings = array_map(fn (array $row, string $sum): array => [
        'label' => $row['label'], 'total' => Money::format($sum), 'parts' => array_map(Money::format(...), array_values($row['values'])),
    ], $rows, $sums);
@endphp
<figure {{ $attributes->class('min-w-0') }}>
    <figcaption class="font-semibold">{{ $title }}</figcaption>
    @if ($range == 0)
        <x-empty icon="reports">{{ $empty }}</x-empty>
    @else
        <div x-data="{ all: @js($readings), at: {{ count($rows) - 1 }} }" x-on:mouseleave="at = {{ count($rows) - 1 }}">
            <p class="flex min-h-6 flex-wrap items-center gap-x-4 text-sm tabular-nums">
                <span class="text-mute" x-text="all[at].label"></span><strong x-text="all[at].total"></strong>
                @if (count($series) > 1)
                    @foreach (array_keys($series) as $index => $key)
                        <span class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="size-2.5 rounded-xs {{ $colours[$key] }}"></span>{{ $series[$key] }} <span x-text="all[at].parts[{{ $index }}]"></span></span>
                    @endforeach
                @endif
            </p>
            <div aria-hidden="true" class="mt-3 grid grid-cols-[auto_minmax(0,1fr)] gap-x-2 text-xs text-mute tabular-nums">
                <div class="relative h-40 text-right">
                    <span class="invisible">{{ Money::format(number_format(max($top, $bottom), 2, '.', '')) }}-</span>
                    @if ($top > 0)<span class="absolute top-0 right-0 -translate-y-1/2 whitespace-nowrap">{{ Money::format(number_format($top, 2, '.', '')) }}</span>@endif
                    <span class="absolute right-0 -translate-y-1/2" style="top: {{ round($top / $range * 100, 2) }}%">0</span>
                    @if ($bottom > 0)<span class="absolute right-0 bottom-0 translate-y-1/2 whitespace-nowrap">{{ Money::format(number_format(-$bottom, 2, '.', '')) }}</span>@endif
                </div>
                <div class="relative flex h-40">
                    @if ($top > 0)<span class="absolute inset-x-0 top-0 h-px bg-line"></span>@endif
                    @if ($bottom > 0)<span class="absolute inset-x-0 bottom-0 h-px bg-line"></span>@endif
                    <span class="absolute inset-x-0 h-px bg-field" style="top: {{ round($top / $range * 100, 2) }}%"></span>
                    @foreach ($rows as $index => $row)
                        <div class="relative flex-1" x-on:mouseenter="at = {{ $index }}" x-on:click="at = {{ $index }}" x-bind:class="at === {{ $index }} && 'bg-ink/5'">
                            @if ((float) $sums[$index] < 0)
                                <span data-below class="absolute inset-x-px mx-auto max-w-6 rounded-b-sm bg-act-pay" style="top: {{ round($top / $range * 100, 2) }}%; height: {{ round(-$sums[$index] / $range * 100, 2) }}%"></span>
                            @else
                                <div class="absolute inset-x-px mx-auto flex max-w-6 flex-col justify-end gap-0.5 overflow-hidden rounded-t-sm" style="bottom: {{ round($bottom / $range * 100, 2) }}%; height: {{ round($sums[$index] / $range * 100, 2) }}%">
                                    @foreach (array_reverse($row['values'], true) as $key => $value)
                                        @if ((float) $value > 0)<span class="min-h-0.5 {{ $colours[$key] }}" style="flex: {{ (float) $value }} 1 0%"></span>@endif
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
                <span></span>
                <div class="mt-1.5 flex">
                    @foreach ($rows as $index => $row)<span class="flex-1 text-center">{{ $index === 0 || ($index + 1) % $every === 0 ? $row['short'] : '' }}</span>@endforeach
                </div>
            </div>
            <details wire:ignore.self class="mt-2">
                <summary class="flex min-h-control w-fit items-center text-sm font-medium text-brand-dark hover:underline">{{ __('home.as_table') }}</summary>
                <x-list-table>
                    <x-slot:head><th scope="col">{{ __('money.date') }}</th>@foreach ($series as $name)<th scope="col" class="text-right">{{ $name }}</th>@endforeach</x-slot:head>
                    @foreach ($rows as $row)
                        <tr class="tabular-nums"><td>{{ $row['label'] }}</td>@foreach ($row['values'] as $value)<td class="text-right whitespace-nowrap">{{ Money::format($value) }}</td>@endforeach</tr>
                    @endforeach
                </x-list-table>
            </details>
        </div>
    @endif
</figure>
