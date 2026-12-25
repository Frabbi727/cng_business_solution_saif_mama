<x-panel :rows="$parts">
    <x-slot:toolbar>
        <x-search-field :label="__('parts.search')" />
        <div class="min-w-32 max-sm:flex-1 sm:w-48"><x-field name="categoryId" :label="__('parts.category')" :options="$filterCategories" wire:model.live="categoryId" /></div>
        <div class="min-w-32 max-sm:flex-1 sm:w-36"><x-field name="show" :label="__('parts.show')" :options="['all' => __('filters.all'), 'low' => __('parts.low'), 'off' => __('settings.off')]" wire:model.live="show" /></div>
        @can('owner')<x-button :href="route('parts.stock.new')" class="max-sm:w-full sm:ml-auto"><x-icon name="plus" />{{ __('parts.add') }}</x-button>@endcan
    </x-slot:toolbar>
    <dl class="flex flex-wrap gap-x-8 gap-y-1 border-b border-line px-4 py-2.5">
        <div class="flex items-baseline gap-2"><dt class="text-sm text-mute">{{ __('parts.count') }}</dt><dd class="font-semibold tabular-nums">{{ $parts->total() }}</dd></div>
        @if ($total !== null)<div class="flex items-baseline gap-2"><dt class="text-sm text-mute">{{ __('parts.stock_value') }}</dt><dd class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($total) }}</dd></div>@endif
    </dl>
    @if ($parts->isEmpty())
        <x-empty icon="parts">{{ __('filters.no_rows') }}</x-empty>
    @else
        <x-list-table>
            <x-slot:head>
                <th scope="col">{{ __('settings.name') }}</th>
                <th scope="col" class="max-lg:hidden">{{ __('parts.category') }}</th>
                <th scope="col" class="text-right max-sm:hidden">{{ __('parts.sale_price') }}</th>
                <th scope="col" class="text-right">{{ __('parts.in_stock') }}</th>
                @can('owner')<th scope="col" class="text-right max-md:hidden">{{ __('parts.stock_value') }}</th>@endcan
                <th scope="col" class="max-sm:hidden"><span class="sr-only">{{ __('common.actions') }}</span></th>
            </x-slot:head>
            @foreach ($parts as $part)
                <tr wire:key="part-{{ $part->id }}">
                    <td>
                        <a href="{{ route('parts.stock.show', $part) }}" class="font-medium break-words text-brand-dark hover:underline">{{ $part->fullName() }}</a>
                        @if ($part->isLow())<x-badge tone="bad" class="ml-2">{{ __('parts.low') }}</x-badge>@endif
                        @if ($part->code)<p class="text-sm text-mute tabular-nums">{{ $part->code }}</p>@endif
                        <p class="text-sm text-mute tabular-nums sm:hidden">{{ App\Support\Money::format($part->sale_price) }}</p>
                    </td>
                    <td class="text-mute max-lg:hidden">{{ $part->category->fullName() }}</td>
                    <td class="text-right whitespace-nowrap tabular-nums max-sm:hidden">{{ App\Support\Money::format($part->sale_price) }}</td>
                    <td class="text-right whitespace-nowrap tabular-nums"><span @class(['font-semibold', 'text-act-pay' => $part->isLow()])>{{ App\Support\Quantity::format($part->qty_on_hand) }}</span> <span class="text-mute">{{ $part->unit->name }}</span></td>
                    @can('owner')<td class="text-right whitespace-nowrap text-mute tabular-nums max-md:hidden">{{ App\Support\Money::format($part->stock_value) }}</td>@endcan
                    <td class="w-px py-1! max-sm:hidden"><div class="flex justify-end">
                        <x-icon-button icon="eye" :href="route('parts.stock.show', $part)" :label="__('common.view').' '.$part->fullName()" />
                        @can('owner')<x-icon-button icon="edit" :href="route('parts.stock.edit', $part)" :label="__('settings.edit').' '.$part->fullName()" />@endcan
                    </div></td>
                </tr>
            @endforeach
        </x-list-table>
    @endif
</x-panel>
