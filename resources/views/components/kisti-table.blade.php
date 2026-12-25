{{-- The kisti of a contract. An open one has a button that collects it, red when it is late. Solid green only ever means collected. --}}
@props(['rows', 'states' => [], 'canCollect' => false])
@use('App\Support\Money')
@use('App\Enums\KistiState')
<x-list-table>
    <x-slot:head>
        <th scope="col">#</th>
        <th scope="col">{{ __('money.date') }}</th>
        <th scope="col" class="max-sm:hidden">{{ __('cng.status') }}</th>
        <th scope="col" class="text-right max-sm:hidden">{{ __('cng.covered') }}</th>
        <th scope="col" class="text-right">{{ __('money.amount') }}</th>
        <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
    </x-slot:head>
    @foreach ($rows as $index => $row)
        @php($state = $states[$index]['state'] ?? null)
        @php($isPaid = Money::compare($row['covered'], $row['amount']) === 0)
        @php($isWaived = $isPaid && $row['collected_on'] === null)
        <tr wire:key="kisti-{{ $row['number'] }}" @class(['bg-brand-pale' => $isPaid && ! $isWaived, 'bg-act-pay/5' => $state === KistiState::Overdue])>
            <td class="w-px text-mute tabular-nums">{{ $row['number'] }}</td>
            <td>
                <span class="whitespace-nowrap tabular-nums">{{ Carbon\CarbonImmutable::parse($row['due_date'])->format('d/m/Y') }}</span>
                @if ($isPaid && $row['days_late'] > 0)<span class="block text-sm text-act-pay sm:hidden">{{ trans_choice('cng.days_late', $row['days_late']) }}</span>@endif
                @if (! $isPaid && $state !== null)<span class="block sm:hidden"><x-badge :tone="$state->tone()">{{ $state->label() }}</x-badge></span>@endif
                @if (! $isPaid && ! Money::isZero($row['covered']))<span class="block text-sm text-mute tabular-nums sm:hidden">{{ __('cng.covered') }} {{ Money::format($row['covered']) }}</span>@endif
            </td>
            <td class="max-sm:hidden">
                @if ($isPaid && ! $isWaived)
                    <span class="whitespace-nowrap text-brand-dark tabular-nums">{{ $row['collected_on']->format('d/m/Y') }}</span>
                    @if ($row['days_late'] > 0)<span class="block text-sm text-act-pay">{{ trans_choice('cng.days_late', $row['days_late']) }}</span>@endif
                @elseif (! $isPaid && $state !== null)
                    <x-badge :tone="$state->tone()">{{ $state->label() }}</x-badge>
                @endif
            </td>
            <td class="text-right whitespace-nowrap text-mute tabular-nums max-sm:hidden">
                @unless (Money::isZero($row['covered'])){{ Money::format(Money::sub($row['covered'], $row['waived'])) }}@endunless
                @unless ($isWaived || Money::isZero($row['waived']))<span class="block text-sm">{{ __('enums.adjustment_type.waiver') }} {{ Money::format($row['waived']) }}</span>@endunless
            </td>
            <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ Money::format($row['amount']) }}</td>
            <td class="w-px py-1!">
                <div class="flex min-h-control items-center justify-end">
                    @if ($isWaived)
                        <x-badge>{{ __('enums.adjustment_type.waiver') }}</x-badge>
                    @elseif ($isPaid)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-brand px-3 py-1 text-sm font-medium whitespace-nowrap text-white"><x-icon name="check" class="size-4" />{{ __('cng.collected') }}</span>
                    @elseif ($canCollect)
                        <x-button :variant="$state === KistiState::Overdue ? 'danger' : 'plain'" wire:click="collect({{ $row['number'] }})" aria-label="{{ __('cng.collect') }} {{ __('cng.covers_short', ['number' => $row['number']]) }}">{{ __('cng.collect') }}</x-button>
                    @endif
                </div>
            </td>
        </tr>
    @endforeach
</x-list-table>
