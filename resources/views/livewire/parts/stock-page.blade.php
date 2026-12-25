<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-end gap-3">
        <div class="w-full sm:max-w-sm sm:flex-1"><x-field name="search" type="search" :label="__('parts.search')" wire:model.live.debounce.300ms="search" /></div>
        <div class="min-w-32 max-sm:flex-1 sm:w-48"><x-field name="categoryId" :label="__('parts.category')" :options="$filterCategories" wire:model.live="categoryId" /></div>
        <div class="min-w-32 max-sm:flex-1 sm:w-36"><x-field name="show" :label="__('parts.show')" :options="['all' => __('filters.all'), 'low' => __('parts.low'), 'off' => __('settings.off')]" wire:model.live="show" /></div>
        @can('owner')
            <x-button wire:click="openForm" class="max-sm:w-full sm:ml-auto"><x-icon name="plus" />{{ __('parts.add') }}</x-button>
        @endcan
    </div>
    <section class="overflow-hidden rounded-lg border border-line bg-white">
        <dl class="flex flex-wrap gap-x-6 gap-y-1 border-b border-line px-4 py-3">
            <div class="flex items-baseline gap-2"><dt class="text-sm text-mute">{{ __('parts.count') }}</dt><dd class="font-semibold tabular-nums">{{ $parts->total() }}</dd></div>
            @if ($total !== null)
                <div class="flex items-baseline gap-2"><dt class="text-sm text-mute">{{ __('parts.stock_value') }}</dt><dd class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($total) }}</dd></div>
            @endif
        </dl>
        @if ($parts->isEmpty())
            <x-empty class="p-4">{{ __('filters.no_rows') }}</x-empty>
        @else
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('settings.name') }}</th>
                    <th scope="col" class="max-lg:hidden">{{ __('parts.category') }}</th>
                    <th scope="col" class="text-right max-sm:hidden">{{ __('parts.sale_price') }}</th>
                    <th scope="col" class="text-right">{{ __('parts.in_stock') }}</th>
                    @can('owner')<th scope="col" class="text-right max-md:hidden">{{ __('parts.stock_value') }}</th>@endcan
                </x-slot:head>
                @foreach ($parts as $part)
                    <tr wire:key="part-{{ $part->id }}">
                        <td>
                            <a href="{{ route('parts.stock.show', $part) }}" class="font-medium break-words text-brand-dark hover:underline">{{ $part->fullName() }}</a>
                            <p class="text-sm text-mute tabular-nums sm:hidden">{{ App\Support\Money::format($part->sale_price) }}</p>
                        </td>
                        <td class="text-mute max-lg:hidden">{{ $part->category->fullName() }}</td>
                        <td class="text-right whitespace-nowrap tabular-nums max-sm:hidden">{{ App\Support\Money::format($part->sale_price) }}</td>
                        <td class="text-right whitespace-nowrap tabular-nums">
                            <span @class(['font-semibold', 'text-act-pay' => $part->isLow()])>{{ App\Support\Quantity::format($part->qty_on_hand) }}</span> {{ $part->unit->name }}
                            @if ($part->isLow())<p class="text-sm text-act-pay">{{ __('parts.low') }}</p>@endif
                        </td>
                        @can('owner')<td class="text-right whitespace-nowrap text-mute tabular-nums max-md:hidden">{{ App\Support\Money::format($part->stock_value) }}</td>@endcan
                    </tr>
                @endforeach
            </x-list-table>
            <div class="border-t border-line px-4 pb-4">{{ $parts->links('components.pagination') }}</div>
        @endif
    </section>
    @if ($choices)
        <x-form-dialog :title="__('parts.add')"><x-part-fields :$choices /></x-form-dialog>
    @endif
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
