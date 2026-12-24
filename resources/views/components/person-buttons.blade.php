{{-- Change, switch off and delete, for the owner only. Pair with the EditsPerson trait. --}}
@props(['person'])
@can('owner')
    <div class="flex flex-wrap gap-2">
        <x-button variant="plain" wire:click="edit">{{ __('settings.edit') }}</x-button>
        <x-button variant="plain" wire:click="askToToggle">{{ $person->is_active ? __('settings.switch_off') : __('settings.switch_on') }}</x-button>
        <x-button variant="plain" class="text-act-pay" wire:click="askToDelete">{{ __('settings.delete') }}</x-button>
    </div>
@endcan
@error('item') <p role="alert" class="rounded-lg bg-act-pay/10 px-4 py-3 font-medium text-act-pay">{{ $message }}</p> @enderror
