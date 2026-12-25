{{-- Change, switch off and delete, for the owner only. Pair with the EditsPerson trait. --}}
@props(['person', 'edit'])
@can('owner')
    <div class="flex">
        <x-icon-button icon="edit" :href="$edit" :label="__('settings.edit')" />
        <x-icon-button icon="power" wire:click="askToToggle" :label="$person->is_active ? __('settings.switch_off') : __('settings.switch_on')" />
        <x-icon-button icon="trash" wire:click="askToDelete" :label="__('settings.delete')" class="hover:bg-act-pay/10! hover:text-act-pay!" />
    </div>
@endcan
