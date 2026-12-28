{{-- Loans with what is owed and what is due next. --}}
@props(['rows', 'empty'])
@use('App\Support\Money')
@use('App\Enums\LoanState')
<x-panel>
    @if ($rows->isEmpty())
        <x-empty icon="loans">{{ $empty }}</x-empty>
    @else
        <x-list-table>
            <x-slot:head>
                <th scope="col">{{ __('loans.loan_name') }}</th>
                <th scope="col" class="max-sm:hidden">{{ __('loans.next_payment') }}</th>
                <th scope="col" class="text-right">{{ __('loans.owed') }}</th>
                <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
            </x-slot:head>
            @foreach ($rows as ['loan' => $loan, 'details' => $details])
                @php($next = $details['next'] === null ? null : Carbon\CarbonImmutable::parse($details['next']['due_date'])->format('d/m/Y').', '.Money::format($details['next']['left']))
                @php($limit = $loan->isCc() && $loan->approved_amount !== null ? __('loans.limit').' '.Money::format($loan->approved_amount) : null)
                <tr wire:key="loan-{{ $loan->id }}">
                    <td>
                        <a href="{{ route('loans.taken.show', $loan) }}" class="font-medium break-words text-brand-dark hover:underline">{{ $loan->name }}</a>
                        @if ($details['state'] !== LoanState::Active)<x-badge :tone="$details['state']->tone()" class="ml-1">{{ $details['state']->label() }}</x-badge>@endif
                        <p class="text-sm break-words text-mute">{{ $loan->lender }}, {{ $loan->kind->label() }}</p>
                        @if ($next ?? $limit)<p class="text-sm text-mute tabular-nums sm:hidden">{{ $next ?? $limit }}</p>@endif
                    </td>
                    <td class="text-mute tabular-nums max-sm:hidden">{{ $next ?? $limit }}</td>
                    <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ Money::format($details['owed']) }}</td>
                    <x-row-actions>
                        @unless (Money::isZero($details['owed']))<x-icon-button icon="out" :href="route('loans.taken.pay', $loan)" :label="__('enums.loan_entry_type.repaid').': '.$loan->name" />@endunless
                        <x-icon-button icon="eye" :href="route('loans.taken.show', $loan)" :label="__('common.view').' '.$loan->name" class="max-sm:hidden" />
                    </x-row-actions>
                </tr>
            @endforeach
        </x-list-table>
    @endif
</x-panel>
