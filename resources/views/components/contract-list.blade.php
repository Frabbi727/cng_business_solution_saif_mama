{{-- Contracts with their baki. Needs customer and unit loaded. --}}
@props(['contracts', 'sums'])
@if ($contracts->isEmpty())
    <x-empty>{{ __('filters.no_rows') }}</x-empty>
@else
    <ul class="divide-y divide-line">
        @foreach ($contracts as $contract)
            <li wire:key="contract-{{ $contract->id }}" class="flex items-center justify-between gap-4 py-3">
                <div class="min-w-0">
                    <a href="{{ route('cng.contracts.show', $contract) }}" @class(['font-medium break-words text-brand-dark hover:underline', 'line-through' => $contract->isCancelled()])>{{ $contract->contract_no }}, {{ $contract->customer->name }}</a>
                    <p class="text-sm break-words text-mute">{{ $contract->date->format('d/m/Y') }}, {{ $contract->unit->name() }}, {{ $contract->unit->chassis_no }}</p>
                </div>
                <div class="text-right">
                    <p class="whitespace-nowrap"><span class="text-sm text-mute">{{ __('people.baki') }}</span> <span class="font-semibold tabular-nums">{{ App\Support\Money::format($sums[$contract->id]['due']) }}</span></p>
                    <p class="text-sm text-mute">{{ $contract->status->label() }}</p>
                </div>
            </li>
        @endforeach
    </ul>
@endif
