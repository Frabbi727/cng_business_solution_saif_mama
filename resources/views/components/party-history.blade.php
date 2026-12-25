{{-- Everything with one customer, supplier or member of staff, with the balance after each. Only the owner gets links to correct it. --}}
@props(['history', 'added', 'taken', 'balanceLabel' => null, 'title' => null])
<x-card :title="$title ?? __('people.history')">
    @if ($history->isEmpty())
        <x-empty>{{ __('filters.no_rows') }}</x-empty>
    @else
        <ul class="divide-y divide-line">
            @foreach ($history as $row)
                <li wire:key="history-{{ $row->id }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3">
                    <div class="min-w-0">
                        <time datetime="{{ $row->date }}" class="text-sm text-mute">{{ Carbon\CarbonImmutable::parse($row->date)->format('d/m/Y') }}</time>
                        @can('owner')
                            <a href="{{ $row->source->correctionUrl() }}" class="block font-medium break-words text-brand-dark hover:underline">{{ $row->source->entryTitle() }}</a>
                        @else
                            <p class="font-medium break-words">{{ $row->source->entryTitle() }}</p>
                        @endcan
                    </div>
                    <div class="flex flex-wrap justify-end gap-x-6 gap-y-1 text-right">
                        @unless (App\Support\Money::isZero($row->added))<p class="whitespace-nowrap tabular-nums"><span class="text-sm text-mute">{{ $added }}</span> {{ App\Support\Money::format($row->added) }}</p>@endunless
                        @unless (App\Support\Money::isZero($row->taken))<p class="whitespace-nowrap tabular-nums"><span class="text-sm text-mute">{{ $taken }}</span> {{ App\Support\Money::format($row->taken) }}</p>@endunless
                        @if ($balanceLabel)<p class="font-semibold whitespace-nowrap tabular-nums"><span class="text-sm font-normal text-mute">{{ $balanceLabel }}</span> {{ App\Support\Money::format($row->balance) }}</p>@else<x-party-balance :balance="$row->balance" />@endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
    {{ $history->links('components.pagination') }}
</x-card>
