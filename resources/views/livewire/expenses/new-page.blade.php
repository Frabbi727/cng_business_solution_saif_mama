<div>
    <x-form-page>
        <x-expense-fields :$form :$categories :$divisions :$months :$staff />
        <x-expense-payment-fields :$form :$toPay :$accounts />
        <a href="{{ route('settings.lists.new', 'expense_categories') }}" class="inline-flex items-center gap-1.5 self-start text-sm font-medium text-brand-dark hover:underline"><x-icon name="plus" class="size-4" />{{ __('expenses.add_name') }}</a>
    </x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
