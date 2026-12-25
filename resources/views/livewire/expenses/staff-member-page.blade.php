<div class="flex flex-col gap-4">
    <x-card class="flex flex-col gap-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <h2 @class(['text-2xl font-semibold break-words', 'line-through' => ! $staff->is_active])>{{ $staff->name }}</h2>
                @if ($staff->phone)<p><a href="tel:{{ $staff->phone }}" class="font-medium text-brand-dark hover:underline">{{ $staff->phone }}</a></p>@endif
            </div>
            <dl><x-amount :label="__('expenses.open_advance')" :value="$open" class="text-2xl" /></dl>
        </div>
        @if ($staff->is_active)<div><x-button :href="route('expenses.advances.new', ['staff' => $staff->id])">{{ __('expenses.give_advance') }}</x-button></div>@endif
        <x-person-buttons :person="$staff" />
    </x-card>
    @if ($isEditing)
        <x-card :title="__('settings.edit')" class="max-w-3xl">
            <form wire:submit="save" class="flex flex-col gap-4">
                <x-staff-fields />
                <div class="flex gap-3"><x-button type="submit">{{ __('common.save') }}</x-button><x-button variant="plain" wire:click="stop">{{ __('settings.stop_editing') }}</x-button></div>
            </form>
        </x-card>
    @endif
    <x-party-history :$history :added="__('expenses.given')" :taken="__('expenses.taken_off')" :balance-label="__('expenses.open_advance')" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
