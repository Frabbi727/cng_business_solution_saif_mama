<div class="flex flex-col gap-4">
    <x-card>
        <div class="grid gap-3 sm:grid-cols-3">
            <x-field name="search" type="search" :label="__('parts.search')" wire:model.live.debounce.300ms="search" />
            <x-field name="categoryId" :label="__('parts.category')" :options="$filterCategories" wire:model.live="categoryId" />
            <x-field name="show" :label="__('parts.show')" :options="['all' => __('filters.all'), 'low' => __('parts.low'), 'off' => __('settings.off')]" wire:model.live="show" />
        </div>
    </x-card>
    <x-card>
        <dl class="mb-2 flex flex-wrap gap-6">
            <div><dt class="text-sm text-mute">{{ __('parts.count') }}</dt><dd class="text-2xl font-bold tabular-nums">{{ $parts->total() }}</dd></div>
            @if ($total !== null)
                <div><dt class="text-sm text-mute">{{ __('parts.stock_value') }}</dt><dd class="text-2xl font-bold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($total) }}</dd></div>
            @endif
        </dl>
        @if ($parts->isEmpty())
            <x-empty>{{ __('filters.no_rows') }}</x-empty>
        @else
            <ul class="divide-y divide-line">
                @foreach ($parts as $part)
                    <li wire:key="part-{{ $part->id }}" class="flex items-center justify-between gap-4 py-3">
                        <div class="min-w-0">
                            <a href="{{ route('parts.stock.show', $part) }}" class="font-medium break-words text-brand-dark underline">{{ $part->fullName() }}</a>
                            <p class="text-sm text-mute">{{ __('parts.sale_price') }}: {{ App\Support\Money::format($part->sale_price) }}</p>
                        </div>
                        <div class="text-right">
                            <p class="font-semibold tabular-nums">{{ App\Support\Quantity::format($part->qty_on_hand) }} {{ $part->unit->name }}</p>
                            @if ($part->isLow())<p class="text-sm font-semibold text-act-pay">{{ __('parts.low') }}</p>@endif
                            @can('owner')<p class="text-sm whitespace-nowrap text-mute tabular-nums">{{ App\Support\Money::format($part->stock_value) }}</p>@endcan
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $parts->links('components.pagination') }}
    </x-card>
    @can('owner')
        <x-card :title="__('parts.add')" class="max-w-3xl">
            <form wire:submit="save" class="flex flex-col gap-4">
                <x-part-fields :$choices />
                <div><x-button type="submit">{{ __('common.save') }}</x-button></div>
            </form>
        </x-card>
    @endcan
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
