{{-- What a CNG cost, group by group. Give it the groups of App\Services\UnitCostBreakdown. --}}
@props(['groups'])
@use('App\Support\Money')
@foreach ($groups as $index => $group)
    @php($isStart = $index === 0)
    <tr>
        <td><p class="font-medium">{{ $group['label'] }}</p>@if ($group['detail'])<p class="text-sm break-words text-mute">{{ $group['detail'] }}</p>@endif</td>
        <td class="whitespace-nowrap text-mute tabular-nums max-sm:hidden">@if ($isStart){{ $group['lines'][0]['date']?->format('d/m/Y') }}@endif</td>
        <td class="text-right font-medium whitespace-nowrap tabular-nums">{{ Money::format($group['total']) }}</td>
        <x-row-actions>@if ($isStart && $group['lines'][0]['url'])<x-icon-button icon="edit" :href="$group['lines'][0]['url']" :label="__('settings.edit').' '.$group['label']" />@endif</x-row-actions>
    </tr>
    @unless ($isStart)
        @foreach ($group['lines'] as $line)
            <tr class="text-sm text-mute">
                <td class="pl-8! break-words">
                    <span @class(['line-through' => $line['deleted']])>{{ $line['label'] }}</span>
                    @if ($line['deleted'])<span class="ml-1">({{ __('enums.unit_status.cancelled') }})</span>@endif
                    <span class="block tabular-nums sm:hidden">{{ $line['date']?->format('d/m/Y') }}</span>
                </td>
                <td class="whitespace-nowrap tabular-nums max-sm:hidden">{{ $line['date']?->format('d/m/Y') }}</td>
                <td @class(['text-right whitespace-nowrap tabular-nums', 'line-through' => $line['deleted']])>{{ Money::format($line['amount']) }}</td>
                <x-row-actions>@if ($line['url'])<x-icon-button :icon="$line['deleted'] ? 'eye' : 'edit'" :href="$line['url']" :label="__('settings.edit').' '.$line['label']" />@endif</x-row-actions>
            </tr>
        @endforeach
    @endunless
@endforeach
