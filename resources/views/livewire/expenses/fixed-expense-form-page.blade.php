<div>
    <x-form-page :back="route('expenses.monthly')">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="form.name" :label="__('settings.name')" maxlength="80" autocomplete="off" />
            <x-field name="form.expense_category_id" :label="__('expenses.name')" :options="$categories" />
            <x-money-field name="form.amount" :label="__('expenses.monthly_amount')" />
            <x-field name="form.day_of_month" :label="__('expenses.day_of_month')" inputmode="numeric" maxlength="2" autocomplete="off" />
            <x-field name="form.division" :label="__('expenses.for')" :options="$divisions" />
            @if (count($staff) > 1)<x-field name="form.staff_id" :label="__('expenses.salary_of')" :options="$staff" />@endif
            <x-field name="form.starts_on" :label="__('expenses.first_month')" :options="$fixedMonths" />
            <x-field name="form.ends_on" :label="__('expenses.last_month')" :options="['' => __('expenses.no_end')] + $fixedMonths" />
        </div>
    </x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
