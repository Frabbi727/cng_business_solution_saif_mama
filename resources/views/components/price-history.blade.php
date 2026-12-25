{{-- Every selling price a product was given, newest first. --}}
@props(['prices'])
@use('App\Support\Money')
@if ($prices->isEmpty())
    <x-empty icon="tag">{{ __('parts.no_history') }}</x-empty>
@else
    <x-list-table>
        <x-slot:head>
            <th scope="col">{{ __('money.date') }}</th><th scope="col" class="text-right">{{ __('parts.old_price') }}</th><th scope="col" class="text-right">{{ __('parts.new_price') }}</th>
            <th scope="col" class="text-right">{{ __('parts.difference') }}</th><th scope="col" class="max-sm:hidden">{{ __('parts.changed_by') }}</th>
        </x-slot:head>
        @foreach ($prices as $log)
            @php([$old, $new] = [$log->old_values['sale_price'] ?? null, $log->new_values['sale_price']])
            @php($difference = $old === null ? null : Money::sub($new, $old))
            <tr wire:key="price-{{ $log->id }}" class="tabular-nums">
                <td class="whitespace-nowrap">{{ $log->created_at->format('d/m/Y') }}</td>
                <td class="text-right whitespace-nowrap text-mute">{{ $old === null ? '—' : Money::format($old) }}</td>
                <td class="text-right font-bold whitespace-nowrap">{{ Money::format($new) }}</td>
                <td class="text-right whitespace-nowrap">@if ($difference === null)<x-badge>{{ __('parts.first_price') }}</x-badge>@else<x-badge :tone="str_starts_with($difference, '-') ? 'bad' : 'good'">{{ str_starts_with($difference, '-') ? '-' : '+' }}{{ Money::format(ltrim($difference, '-')) }}</x-badge>@endif</td>
                <td class="text-mute max-sm:hidden">{{ $log->user?->name ?? __('filters.nobody') }}</td>
            </tr>
        @endforeach
    </x-list-table>
@endif
