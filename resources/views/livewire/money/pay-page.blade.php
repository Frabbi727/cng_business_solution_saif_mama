<div>
    <x-item-error class="mb-4 max-w-2xl" />
    @unless (App\Support\Money::isZero($unpaidBills))
        <x-card class="mb-4 flex max-w-2xl flex-wrap items-center justify-between gap-4">
            <dl><x-amount :label="__('expenses.total_unpaid')" :value="$unpaidBills" class="text-xl" /></dl>
            <x-button variant="plain" :href="route('expenses.unpaid')">{{ __('menu.expenses_unpaid') }}</x-button>
        </x-card>
    @endunless
    <x-card class="max-w-2xl">
        <form wire:submit="save" class="flex flex-col gap-4">
            <x-supplier-payment-fields :$form :$types :$suppliers :$accounts :$balance />
            <div><x-button type="submit">{{ __('common.save') }}</x-button></div>
        </form>
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
