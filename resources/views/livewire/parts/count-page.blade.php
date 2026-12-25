<div class="flex flex-col gap-4">
    <x-item-error class="max-w-3xl" />
    <x-card class="max-w-3xl">
        <form wire:submit="save" class="flex flex-col gap-4">
            <x-adjustment-fields :$form :$part :$found :search="$partSearch" :$kinds />
            <div><x-button type="submit">{{ __('common.save') }}</x-button></div>
        </form>
    </x-card>
    <x-filter-bar :$preset :error="$dateError" />
    <x-card :title="__('parts.counts')">
        @if ($adjustments->isEmpty())
            <x-empty>{{ __('filters.no_rows') }}</x-empty>
        @else
            <ul class="divide-y divide-line">
                @foreach ($adjustments as $adjustment)
                    <li wire:key="adjustment-{{ $adjustment->id }}" class="flex items-center justify-between gap-4 py-3">
                        <div class="min-w-0">
                            <a href="{{ $adjustment->correctionUrl() }}" class="font-medium break-words text-brand-dark hover:underline">{{ $adjustment->part->fullName() }}</a>
                            <p class="text-sm break-words text-mute">{{ collect([$adjustment->date->format('d/m/Y'), $adjustment->reason->label(), $adjustment->note])->filter()->join(', ') }}</p>
                        </div>
                        <div class="text-right whitespace-nowrap tabular-nums">
                            <p class="font-semibold">{{ App\Support\Quantity::format($adjustment->qty_change) }} {{ $adjustment->part->unit->name }}</p>
                            <p class="text-sm text-mute">{{ App\Support\Money::format($adjustment->value_change) }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $adjustments->links('components.pagination') }}
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
