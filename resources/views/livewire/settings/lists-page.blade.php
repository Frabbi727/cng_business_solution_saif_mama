<div class="flex flex-col gap-4">
    <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('menu.settings_lists') }}">
        @foreach (App\Enums\ListType::cases() as $choice)
            <button type="button" wire:key="tab-{{ $choice->value }}" wire:click="$set('tab', '{{ $choice->value }}')" aria-pressed="{{ $list === $choice ? 'true' : 'false' }}"
                class="min-h-11 shrink-0 rounded-full border border-line bg-white px-4 font-medium aria-pressed:border-brand aria-pressed:bg-brand aria-pressed:text-white">{{ $choice->label() }}</button>
        @endforeach
    </div>
    <div class="grid items-start gap-4 lg:grid-cols-[2fr_3fr]">
        <x-card :title="$editingId ? __('settings.change_item') : __('settings.add_item')">
            <form wire:submit="save" class="flex flex-col gap-4">
                @if ($parentOptions !== null)
                    <x-field name="form.parent_id" :label="$list === App\Enums\ListType::CngModels ? __('settings.brand') : __('settings.under_category')" :options="$parentOptions" />
                @endif
                <x-field name="form.name" :label="__('settings.name')" maxlength="80" />
                @if ($list === App\Enums\ListType::Brands)
                    <x-field name="form.used_for" :label="__('settings.used_for')" :options="$brandUses" />
                @endif
                <div class="flex gap-3">
                    <x-button type="submit">{{ __('common.save') }}</x-button>
                    @if ($editingId)
                        <x-button variant="plain" wire:click="stopEditing">{{ __('settings.stop_editing') }}</x-button>
                    @endif
                </div>
            </form>
        </x-card>
        <x-card>
            <x-field name="search" type="search" :label="__('settings.search')" wire:model.live.debounce.300ms="search" />
            @error('item') <p role="alert" class="mt-3 rounded-lg bg-act-pay/10 px-4 py-3 font-medium text-act-pay">{{ $message }}</p> @enderror
            @if ($items->isEmpty())
                <x-empty class="mt-4">{{ $search === '' ? __('settings.list_empty') : __('settings.nothing_found') }}</x-empty>
            @else
                <ul class="mt-2 divide-y divide-line">
                    @foreach ($items as $item)
                        <li wire:key="{{ $list->value }}-{{ $item->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2">
                            <div class="min-w-40 flex-1">
                                <p @class(['font-medium break-words', 'text-mute line-through' => ! $item->is_active])>{{ $item->name }}</p>
                                <p class="text-sm text-mute">
                                    @if ($list->parentColumn() && $item->parent) {{ $item->parent->name }} @endif
                                    @if ($list === App\Enums\ListType::Brands) {{ $item->used_for->label() }} @endif
                                    @unless ($item->is_active) {{ __('settings.off') }} @endunless
                                </p>
                            </div>
                            <div class="flex gap-1">
                                <x-button variant="plain" class="px-3 text-sm" wire:click="edit({{ $item->id }})" :aria-label="__('settings.edit').' '.$item->name">{{ __('settings.edit') }}</x-button>
                                @unless ($item->isProtected())
                                <x-button variant="plain" class="px-3 text-sm" wire:click="askToToggle({{ $item->id }})" :aria-label="($item->is_active ? __('settings.switch_off') : __('settings.switch_on')).' '.$item->name">{{ $item->is_active ? __('settings.switch_off') : __('settings.switch_on') }}</x-button>
                                <x-button variant="plain" class="px-3 text-sm text-act-pay" wire:click="askToDelete({{ $item->id }})" :aria-label="__('settings.delete').' '.$item->name">{{ __('settings.delete') }}</x-button>
                                @endunless
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
            {{ $items->links('components.pagination') }}
        </x-card>
    </div>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
