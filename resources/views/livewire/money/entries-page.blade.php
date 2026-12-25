@use('App\Support\Money')
<div class="flex flex-col gap-4">
    <x-filter-bar :$preset :error="$dateError">
        <x-field name="type" :label="__('money.what_kind')" :options="$types" wire:model.live="type" />
        <x-field name="accountId" :label="__('money.account')" :options="$accounts" wire:model.live="accountId" />
        <x-field name="status" :label="__('money.deleted_or_not')" :options="$statuses" wire:model.live="status" />
        <x-field name="search" type="search" :label="__('filters.search')" wire:model.live.debounce.300ms="search" />
    </x-filter-bar>
    @if ($status !== 'deleted')
        <x-figures>
            <x-figure :label="__('money.total_in')" :value="Money::format($totals['in'])" tone="good" />
            <x-figure :label="__('money.total_out')" :value="Money::format($totals['out'])" tone="bad" />
            <x-figure :label="__('money.total_moved')" :value="Money::format($totals['moved'])" />
        </x-figures>
    @endif
    <x-panel :rows="$entries">
        @if ($entries->isEmpty())
            <x-empty icon="money">{{ __('filters.no_rows') }}</x-empty>
        @else
            <x-list-table>
                <x-slot:head>
                    <th scope="col" class="max-sm:hidden">{{ __('money.date') }}</th>
                    <th scope="col">{{ __('common.entry') }}</th>
                    <th scope="col" class="max-md:hidden">{{ __('filters.value') }}</th>
                    <th scope="col" class="text-right">{{ __('money.amount') }}</th>
                    <th scope="col" class="max-sm:hidden"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </x-slot:head>
                @foreach ($entries as $entry)
                    <tr wire:key="entry-{{ $entry->id }}" @class(['text-mute line-through' => $entry->isCancelled()])>
                        <td class="whitespace-nowrap text-mute tabular-nums max-sm:hidden">{{ $entry->date->format('d/m/Y') }}</td>
                        <td>
                            <a href="{{ route('money.entries.edit', $entry) }}" class="font-medium text-brand-dark hover:underline">{{ $entry->entryTitle() }}</a>
                            <p class="text-sm break-words text-mute md:hidden">{{ $entry->entryDetail() }}</p>
                            <p class="text-sm text-mute tabular-nums sm:hidden">{{ $entry->date->format('d/m/Y') }}</p>
                        </td>
                        <td class="break-words text-mute max-md:hidden">{{ $entry->entryDetail() }}</td>
                        <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ Money::format($entry->amount) }}</td>
                        <td class="w-px py-1! max-sm:hidden"><div class="flex justify-end"><x-icon-button :icon="$entry->isCancelled() ? 'eye' : 'edit'" :href="route('money.entries.edit', $entry)" :label="$entry->isCancelled() ? __('common.view') : __('settings.edit')" /></div></td>
                    </tr>
                @endforeach
            </x-list-table>
        @endif
    </x-panel>
</div>
