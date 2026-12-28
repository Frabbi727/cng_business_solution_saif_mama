{{-- Entries under the day they are for, with one search box and a period. A row opens its view address, or else its correction. Pair with the App\Livewire\Concerns\ShowsMoneyHistory trait. --}}
@props(['title', 'rows', 'searchLabel', 'search', 'preset', 'error' => null, 'actions' => null])
@php($isFiltered = trim($search) !== '' || $preset !== App\Enums\DatePreset::All->value)
@php($signs = ['in' => '+', 'out' => '−', 'moved' => ''])
@php($canPrint = $rows->contains(fn (array $row): bool => (bool) ($row['print'] ?? null)))
<x-panel :$title :$rows :$actions>
    <x-slot:toolbar>
        <x-search-field :label="$searchLabel" class="sm:max-w-none!" />
        <select id="preset" wire:model.live="preset" aria-label="{{ __('filters.period') }}" class="min-h-control rounded-md border border-field bg-white px-3 max-sm:w-full">
            @foreach (App\Enums\DatePreset::cases() as $choice)<option value="{{ $choice->value }}">{{ $choice->label() }}</option>@endforeach
        </select>
        @if ($preset === App\Enums\DatePreset::Own->value)
            <div class="grid w-full grid-cols-2 gap-3">
                <x-field name="from" type="date" :label="__('filters.from')" wire:model.live="from" />
                <x-field name="to" type="date" :label="__('filters.to')" wire:model.live="to" />
            </div>
        @endif
        @if ($error)<p role="alert" class="w-full font-medium text-act-pay">{{ $error }}</p>@endif
    </x-slot:toolbar>
    <div wire:loading.class="opacity-50" wire:target="search, preset, from, to, clearHistoryFilters, previousPage, nextPage" class="transition-opacity">
        @if ($rows->isEmpty())
            @if ($isFiltered)
                <x-empty icon="search">{{ trim($search) === '' ? __('money.none_in_period') : __('money.none_match', ['words' => trim($search)]) }}
                    <x-slot:action><x-button variant="plain" wire:click="clearHistoryFilters">{{ __('money.show_everything') }}</x-button></x-slot:action>
                </x-empty>
            @else
                <x-empty icon="money">{{ __('common.no_entries') }}</x-empty>
            @endif
        @else
            @foreach ($rows->groupBy(fn (array $row): string => $row['date']->toDateString()) as $day => $entries)
                @php($date = $entries->first()['date'])
                <section wire:key="day-{{ $day }}">
                    <h3 class="border-b border-line bg-page px-4 py-1.5 text-sm font-medium text-mute tabular-nums">@if ($date->isToday()){{ __('enums.date_preset.today') }}, @elseif ($date->isYesterday()){{ __('money.yesterday') }}, @endif{{ $date->format('d/m/Y') }}</h3>
                    <ul class="divide-y divide-line [section:not(:last-child)>&]:border-b [section:not(:last-child)>&]:border-line">
                        @foreach ($entries as $row)
                            <li wire:key="entry-{{ $row['id'] }}" class="relative flex items-center gap-3 py-2.5 pr-1 pl-4 hover:bg-page">
                                <span aria-hidden="true" @class(['grid size-8 shrink-0 place-items-center rounded-full', match (true) {
                                    $row['deleted'], $row['way'] === 'moved' => 'bg-page text-mute', $row['way'] === 'in' => 'bg-brand-pale text-brand-dark', default => 'bg-act-pay/10 text-act-pay',
                                }])><x-icon :name="$row['way'] === 'moved' ? 'swap' : $row['way']" class="size-4" /></span>
                                <div class="min-w-0 flex-1">
                                    <p @class(['font-medium break-words', 'text-mute line-through' => $row['deleted']])>@if ($row['view'] ?? $row['url'])<a href="{{ $row['view'] ?? $row['url'] }}" class="after:absolute after:inset-0 hover:text-brand-dark">{{ $row['title'] }}</a>@else{{ $row['title'] }}@endif</p>
                                    <p class="text-sm break-words text-mute tabular-nums">{{ $row['detail'] }} <span @class(['block sm:inline', "sm:before:mr-1 sm:before:content-['·']" => filled($row['detail'])])>{{ $row['by'] }}</span></p>
                                    @if ($row['note'])<p class="text-sm break-words">{{ $row['note'] }}</p>@endif
                                </div>
                                <div class="flex shrink-0 flex-col items-end gap-0.5">
                                    <p @class(['text-lg leading-6 font-semibold whitespace-nowrap tabular-nums', match (true) {
                                        $row['deleted'] => 'text-mute line-through', $row['way'] === 'in' => 'text-brand-dark', $row['way'] === 'out' => 'text-act-pay', default => '',
                                    }])>{{ $signs[$row['way']] }}{{ $row['amount'] }}</p>
                                    @if ($row['deleted'])<x-badge tone="bad">{{ __('parts.deleted') }}</x-badge>@endif
                                </div>
                                <div @class(['relative flex min-w-control shrink-0 justify-end max-sm:flex-col', 'sm:min-w-[calc(2*var(--spacing-control))]' => $canPrint])>
                                    @if (! $row['deleted'] && ($row['print'] ?? null))<x-icon-button icon="print" :href="$row['print']" :label="__('people.print_receipt').': '.$row['title']" />@endif
                                    @if ($row['url'])<x-icon-button :icon="$row['deleted'] ? 'eye' : 'edit'" :href="$row['url']" :label="($row['deleted'] ? __('common.view') : __('settings.edit')).': '.$row['title']" />@endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        @endif
    </div>
</x-panel>
