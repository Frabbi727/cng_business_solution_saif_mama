<div class="flex flex-col gap-4">
    <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('menu.settings_lists') }}">
        @foreach (App\Enums\ListType::cases() as $choice)
            <button type="button" wire:key="tab-{{ $choice->value }}" wire:click="$set('tab', '{{ $choice->value }}')" aria-pressed="{{ $list === $choice ? 'true' : 'false' }}"
                class="min-h-control shrink-0 rounded-full border border-line bg-white px-4 font-medium aria-pressed:border-ink aria-pressed:bg-ink aria-pressed:text-white">{{ $choice->label() }}</button>
        @endforeach
    </div>
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="w-full sm:max-w-md"><x-field name="search" type="search" :label="__('settings.search')" wire:model.live.debounce.300ms="search" /></div>
        <x-button wire:click="openForm" class="max-sm:w-full"><x-icon name="plus" />{{ __('settings.add_item') }}</x-button>
    </div>
    <x-item-error />
    <section class="overflow-hidden rounded-lg border border-line bg-white">
        @if ($items->isEmpty())
            <x-empty class="p-4">{{ $search === '' ? __('settings.list_empty') : __('settings.nothing_found') }}</x-empty>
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
                            <p @class(['font-medium break-words', 'text-mute line-through' => ! $item->is_active])>{{ $item->name }}</p>
                            @if ($detail)<p class="text-sm text-mute sm:hidden">{{ $detail }}</p>@endif
                            @unless ($item->is_active)<p class="text-sm text-mute">{{ __('settings.off') }}</p>@endunless
                        </td>
                        @if ($hasDetail)<td class="text-mute max-sm:hidden">{{ $detail }}</td>@endif
                        <td class="w-px"><div class="flex justify-end">
                            <x-icon-button icon="edit" wire:click="edit({{ $item->id }})" :label="__('settings.edit').' '.$item->name" />
                            @unless ($item->isProtected())
                                <x-icon-button icon="power" wire:click="askToToggle({{ $item->id }})" :label="($item->is_active ? __('settings.switch_off') : __('settings.switch_on')).' '.$item->name" />
                                <x-icon-button icon="trash" wire:click="askToDelete({{ $item->id }})" :label="__('settings.delete').' '.$item->name" class="hover:text-act-pay" />
                            @endunless
                        </div></td>
                    </tr>
                @endforeach
            </x-list-table>
            <div class="border-t border-line px-4 pb-4">{{ $items->links('components.pagination') }}</div>
        @endif
    </section>
    @if ($isFormOpen)
        <x-form-dialog :title="($editingId ? __('settings.change_item') : __('settings.add_item')).': '.$list->label()">
            <div class="flex flex-col gap-4">
                @if ($parentOptions !== null)
                    <x-field name="form.parent_id" :label="$list === App\Enums\ListType::CngModels ? __('settings.brand') : __('settings.under_category')" :options="$parentOptions" wire:model.live="form.parent_id" />
                @endif
                <x-field name="form.name" :label="__('settings.name')" maxlength="80" />
                @if ($kinds !== null)
                    <x-field name="form.kind" :label="__('settings.kind')" :options="$kinds" />
                @endif
                @if ($list === App\Enums\ListType::Brands)
                    <x-field name="form.used_for" :label="__('settings.used_for')" :options="$brandUses" />
                @endif
            </div>
        </x-form-dialog>
    @endif
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
