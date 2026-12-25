<div class="flex flex-col gap-4">
    <x-card class="flex flex-col gap-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <h2 @class(['text-2xl font-semibold break-words', 'line-through' => ! $customer->is_active])>{{ $customer->name }}</h2>
                <p><a href="tel:{{ $customer->phone }}" class="font-medium text-brand-dark hover:underline">{{ $customer->phone }}</a></p>
                <p class="text-sm break-words text-mute">{{ __('people.nid') }}: {{ $customer->nid }}</p>
                @if ($customer->address)<p class="text-sm break-words text-mute">{{ $customer->address }}</p>@endif
                @if ($customer->guarantor_name || $customer->guarantor_phone)
                    <p class="text-sm break-words text-mute">{{ __('people.guarantor') }}: {{ collect([$customer->guarantor_name, $customer->guarantor_phone])->filter()->join(', ') }}</p>
                @endif
            </div>
            <p class="rounded-xl bg-brand-dark px-5 py-3 text-white">{{ __('people.total_baki') }}<span class="block text-2xl font-bold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($baki) }}</span></p>
        </div>
        <x-person-buttons :person="$customer" />
    </x-card>
    @if ($isEditing)
        <x-card :title="__('people.change_customer')" class="max-w-3xl">
            <form wire:submit="save" class="flex flex-col gap-4">
                <x-customer-fields />
                <div class="flex gap-3">
                    <x-button type="submit">{{ __('common.save') }}</x-button>
                    <x-button variant="plain" wire:click="stop">{{ __('settings.stop_editing') }}</x-button>
                </div>
            </form>
        </x-card>
    @endif
    <x-card :title="__('menu.cng_contracts')"><x-contract-list :$contracts :$sums /></x-card>
    @if ($partSales->total() > 0)
        <x-card :title="__('menu.parts_sales')"><x-part-sale-list :sales="$partSales" :sums="$saleSums" />{{ $partSales->links('components.pagination') }}</x-card>
    @endif
    <x-party-history :$history :added="__('people.baki_added')" :taken="__('people.baki_paid')" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
