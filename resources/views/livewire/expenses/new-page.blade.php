<div>
    <x-item-error class="mb-4 max-w-3xl" />
    <x-card class="max-w-3xl">
        <form wire:submit="save" class="flex flex-col gap-4">
            <x-expense-fields :$form :$categories :$divisions :$months :$staff />
            <x-expense-payment-fields :$form :$toPay :$accounts />
            <div class="flex flex-wrap items-center gap-4"><x-button type="submit">{{ __('common.save') }}</x-button><a href="{{ route('settings.lists') }}" class="inline-flex min-h-control items-center font-medium text-brand-dark hover:underline">{{ __('expenses.add_name') }}</a></div>
        </form>
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
