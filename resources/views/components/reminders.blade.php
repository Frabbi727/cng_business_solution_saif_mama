{{-- What to collect and pay, by when. With a limit each group shows its first rows, and a link leads to the rest. --}}
@props(['groups', 'limit' => null])
@use('App\Support\Money')
@use('Carbon\CarbonImmutable')
<x-panel :title="__('reminders.title')" {{ $attributes }}>
    @if ($limit)<x-slot:actions><a href="{{ route('reminders') }}" class="text-sm font-medium text-brand-dark hover:underline">{{ __('home.see_all', ['count' => collect($groups)->sum(fn ($rows) => $rows->count())]) }}</a></x-slot:actions> @endif
    @forelse ($groups as $group => $rows)
        @php($shown = $limit ? $rows->take($limit) : $rows)
        <section aria-labelledby="reminders-{{ $group }}">
            <h3 id="reminders-{{ $group }}" @class(['flex items-center gap-2 border-b border-line px-4 py-2 text-sm font-semibold max-sm:px-3', 'bg-act-pay/10 text-act-pay' => $group === 'late', 'bg-sun text-sun-ink' => $group === 'today', 'bg-page text-mute' => ! in_array($group, ['late', 'today'], true)])>
                {{ __('reminders.group.'.$group) }} <span class="tabular-nums">({{ $rows->count() }})</span>
            </h3>
            <ul class="divide-y divide-line border-b border-line">
                @foreach ($shown as $row)
                    <li wire:key="{{ $row['key'] }}" class="flex items-center gap-3 px-4 py-2 hover:bg-page max-sm:gap-2 max-sm:px-3">
                        <x-badge :tone="$row['collect'] ? 'good' : 'bad'" class="shrink-0">{{ __($row['collect'] ? 'reminders.collect' : 'reminders.pay') }}</x-badge>
                        <div class="min-w-0 flex-1">
                            <a href="{{ $row['url'] }}" class="font-medium break-words text-brand-dark hover:underline">{{ $row['name'] }}</a>
                            <p class="text-sm break-words text-mute">{{ $row['about'] }}</p>
                        </div>
                        <div class="text-right whitespace-nowrap tabular-nums">
                            <p class="font-semibold">{{ Money::format($row['amount']) }}</p>
                            @if ($row['date'])
                                @php($date = CarbonImmutable::parse($row['date']))
                                <p @class(['text-sm', 'text-act-pay' => $group === 'late', 'text-mute' => $group !== 'late'])>{{ $date->format('d/m/Y') }}@if ($group === 'late')<span class="max-sm:block">, {{ __('reminders.days_late', ['days' => (int) $date->diffInDays(today())]) }}</span>@endif</p>
                            @endif
                        </div>
                        <div class="flex shrink-0 justify-end sm:w-22">
                            @if ($row['phone'])<x-icon-button icon="phone" href="tel:{{ $row['phone'] }}" :label="__('home.call').' '.$row['name']" />@endif
                            @if ($row['receive'])<x-icon-button icon="money" :href="$row['receive']" :label="__('menu.money_receive').': '.$row['name']" class="max-sm:hidden" />@endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @empty
        <x-empty icon="check">{{ __('reminders.none') }}</x-empty>
    @endforelse
</x-panel>
