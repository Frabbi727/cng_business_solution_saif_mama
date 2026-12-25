<div class="flex flex-col gap-4">
    <x-card class="flex flex-col gap-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <h2 @class(['text-2xl font-semibold break-words', 'line-through' => ! $supplier->is_active])>{{ $supplier->name }}</h2>
                @if ($supplier->phone)<p><a href="tel:{{ $supplier->phone }}" class="font-medium text-brand-dark hover:underline">{{ $supplier->phone }}</a></p>@endif
                @if ($supplier->address)<p class="text-sm break-words text-mute">{{ $supplier->address }}</p>@endif
            </div>
            <x-party-balance :balance="$balance" class="text-2xl" />
        </div>
        <div class="flex flex-wrap gap-3">
            <x-button :href="route('money.pay', ['supplier' => $supplier->id])">{{ __('people.pay') }}</x-button>
            <x-button variant="plain" :href="route('parts.supplier-returns.new', ['supplier' => $supplier->id])">{{ __('parts.new_supplier_return') }}</x-button>
        </div>
        <x-person-buttons :person="$supplier" />
    </x-card>
    @if ($isEditing)
        <x-card :title="__('people.change_supplier')" class="max-w-3xl">
            <form wire:submit="save" class="flex flex-col gap-4">
                <x-supplier-fields />
                <div class="flex gap-3">
                    <x-button type="submit">{{ __('common.save') }}</x-button>
                    <x-button variant="plain" wire:click="stop">{{ __('settings.stop_editing') }}</x-button>
                </div>
            </form>
        </x-card>
    @endif
    <x-party-history :$history :added="__('people.dena_added')" :taken="__('people.dena_paid')" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
