{{-- What an expense is. Pair with the App\Livewire\Concerns\HasExpenseForm trait. --}}
@props(['form', 'categories', 'divisions', 'months', 'staff'])
<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="form.expense_category_id" :label="__('expenses.name')" :options="$categories" />
    <x-money-field name="form.amount" :label="__('money.amount')" wire:model.live.debounce.500ms="form.amount" />
    <x-field name="form.division" :label="__('expenses.for')" :options="$divisions" />
    <x-field name="form.period" :label="__('expenses.month')" :options="$months" />
    @if (count($staff) > 1)<x-field name="form.staff_id" :label="__('expenses.salary_of')" :options="$staff" wire:model.live="form.staff_id" />@endif
    @if (($form['staff_id'] ?? '') !== '')<x-money-field name="form.advance_used" :label="__('expenses.advance_used')" wire:model.live.debounce.500ms="form.advance_used" />@endif
</div>
