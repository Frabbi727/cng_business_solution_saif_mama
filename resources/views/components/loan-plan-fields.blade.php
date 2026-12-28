{{-- The installments of a loan. Pair with the App\Livewire\Concerns\ReviewsLoanPlan trait. --}}
@props(['every'])
<div class="grid items-start gap-4 sm:grid-cols-2">
    <x-field name="form.installments" inputmode="numeric" autocomplete="off" :label="__('loans.how_many')" maxlength="3" />
    <x-money-field name="form.installment_amount" :label="__('loans.installment_amount')" />
    <x-field name="form.every_months" :label="__('loans.how_often')" :options="$every" />
    <x-field name="form.first_due_date" type="date" :label="__('loans.first_due_date')" />
    {{ $slot }}
</div>
