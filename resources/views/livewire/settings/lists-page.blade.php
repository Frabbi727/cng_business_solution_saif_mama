<div class="flex flex-col gap-4">
    <div class="tab-list border-b border-line" role="group" aria-label="{{ __('menu.settings_lists') }}">
        @foreach (App\Enums\ListType::cases() as $choice)
            <button type="button" wire:key="tab-{{ $choice->value }}" wire:click="$set('tab', '{{ $choice->value }}')" aria-pressed="{{ $list === $choice ? 'true' : 'false' }}" class="tab">{{ $choice->label() }}</button>
        @endforeach
    </div>
    <x-item-error />
    <x-panel :rows="$items">
        <x-slot:toolbar>
            <x-search-field :label="__('settings.search')" />
            <x-button :href="route('settings.lists.new', $list->value)" class="max-sm:w-full sm:ml-auto"><x-icon name="plus" />{{ __('settings.add_item') }}</x-button>
        </x-slot:toolbar>
        @if ($items->isEmpty())
            <x-empty>{{ $search === '' ? __('settings.list_empty') : __('settings.nothing_found') }}</x-empty>
        @else
            @php($hasDetail = $list->parentColumn() !== null || $list === App\Enums\ListType::Brands)
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('settings.name') }}</th>
                    @if ($hasDetail)<th scope="col" class="max-sm:hidden">{{ $list === App\Enums\ListType::Brands ? __('settings.used_for') : ($list === App\Enums\ListType::CngModels ? __('settings.brand') : __('settings.under_category')) }}</th>@endif
                    <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </x-slot:head>
                @foreach ($items as $item)
                    @php($detail = $list === App\Enums\ListType::Brands ? $item->used_for->label() : ($hasDetail ? $item->parent?->name : null))
                    <tr wire:key="{{ $list->value }}-{{ $item->id }}">
                        <td>
                            <p class="font-medium break-words">{{ $item->name }}@unless ($item->is_active)<x-badge class="ml-2">{{ __('settings.off') }}</x-badge>@endunless</p>
                            @if ($detail)<p class="text-sm text-mute sm:hidden">{{ $detail }}</p>@endif
                        </td>
                        @if ($hasDetail)<td class="text-mute max-sm:hidden">{{ $detail }}</td>@endif
                        <td class="w-px py-1!"><div class="flex justify-end">
                            <x-icon-button icon="edit" :href="route('settings.lists.edit', [$list->value, $item->id])" :label="__('settings.edit').' '.$item->name" />
                            @unless ($item->isProtected())
                                <x-icon-button icon="power" wire:click="askToToggle({{ $item->id }})" :label="($item->is_active ? __('settings.switch_off') : __('settings.switch_on')).' '.$item->name" />
                                <x-icon-button icon="trash" wire:click="askToDelete({{ $item->id }})" :label="__('settings.delete').' '.$item->name" class="hover:text-act-pay" />
                            @endunless
                        </div></td>
                    </tr>
                @endforeach
            </x-list-table>
        @endif
    </x-panel>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
