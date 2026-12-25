{{-- Everything with one customer, supplier or member of staff, with the balance after each. Only the owner gets links to correct it. --}}
@props(['history', 'added', 'taken', 'balanceLabel' => null, 'title' => null])
<x-panel :rows="$history" :$title>
    @if ($history->isEmpty())
        <x-empty>{{ __('common.no_entries') }}</x-empty>
    @else
        <x-list-table>
            <x-slot:head>
                <th scope="col" class="max-sm:hidden">{{ __('money.date') }}</th>
                <th scope="col">{{ __('common.entry') }}</th>
                <th scope="col" class="text-right max-sm:hidden">{{ $added }}</th>
                <th scope="col" class="text-right max-sm:hidden">{{ $taken }}</th>
                <th scope="col" class="text-right">{{ $balanceLabel ?? __('people.balance') }}</th>
            </x-slot:head>
            @foreach ($history as $row)
                @php($date = Carbon\CarbonImmutable::parse($row->date)->format('d/m/Y'))
                <tr wire:key="history-{{ $row->id }}">
                    <td class="whitespace-nowrap text-mute tabular-nums max-sm:hidden">{{ $date }}</td>
                    <td>
                        @can('owner')
                            <a href="{{ $row->source->correctionUrl() }}" class="font-medium break-words text-brand-dark hover:underline">{{ $row->source->entryTitle() }}</a>
                        @else
                            <span class="font-medium break-words">{{ $row->source->entryTitle() }}</span>
                        @endcan
                        <p class="text-sm text-mute tabular-nums sm:hidden">{{ $date }}<br>
                            @unless (App\Support\Money::isZero($row->added)){{ $added }} {{ App\Support\Money::format($row->added) }}@endunless
                            @unless (App\Support\Money::isZero($row->taken)){{ $taken }} {{ App\Support\Money::format($row->taken) }}@endunless</p>
                    </td>
                    @foreach ([$row->added, $row->taken] as $amount)
                        <td class="text-right whitespace-nowrap tabular-nums max-sm:hidden">@unless (App\Support\Money::isZero($amount)){{ App\Support\Money::format($amount) }}@endunless</td>
                    @endforeach
                    <td class="text-right font-semibold whitespace-nowrap tabular-nums">@if ($balanceLabel){{ App\Support\Money::format($row->balance) }}@else<x-party-balance :balance="$row->balance" />@endif</td>
                </tr>
            @endforeach
        </x-list-table>
    @endif
</x-panel>
