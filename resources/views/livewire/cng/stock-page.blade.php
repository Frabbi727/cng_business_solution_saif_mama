<div class="flex flex-col gap-4">
    <x-card>
        <div class="grid gap-3 sm:grid-cols-3">
            <x-field name="search" type="search" :label="__('cng.search')" wire:model.live.debounce.300ms="search" />
            <x-field name="brandId" :label="__('cng.brand')" :options="$brands" wire:model.live="brandId" />
            <x-field name="status" :label="__('cng.status')" :options="$statuses" wire:model.live="status" />
        </div>
    </x-card>
    <x-card>
        <dl class="mb-2 flex flex-wrap gap-6">
            <div><dt class="text-sm text-mute">{{ __('cng.count') }}</dt><dd class="text-2xl font-bold tabular-nums">{{ $units->total() }}</dd></div>
            @if ($total !== null)
                <div><dt class="text-sm text-mute">{{ __('cng.total_cost') }}</dt><dd class="text-2xl font-bold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($total) }}</dd></div>
            @endif
        </dl>
        @if ($units->isEmpty())
            <x-empty>{{ __('filters.no_rows') }}</x-empty>
        @else
            <ul class="divide-y divide-line">
                @foreach ($units as $unit)
                    <li wire:key="unit-{{ $unit->id }}" class="flex items-center justify-between gap-4 py-3">
                        <div class="min-w-0">
                            <a href="{{ route('cng.stock.show', $unit) }}" class="font-medium break-words text-brand-dark hover:underline">{{ $unit->name() }}</a>
                            <p class="text-sm break-words text-mute">{{ __('cng.chassis_no') }}: {{ $unit->chassis_no }}, {{ __('cng.engine_no') }}: {{ $unit->engine_no }}</p>
                        </div>
                        @can('owner')<p class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($unit->total_cost) }}</p>@endcan
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $units->links('components.pagination') }}
    </x-card>
</div>
