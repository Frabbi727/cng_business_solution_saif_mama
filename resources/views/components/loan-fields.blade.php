{{-- What is written about a loan besides its money. --}}
@props(['form'])
<div class="grid items-start gap-4 sm:grid-cols-2">
    <x-money-field name="form.approved_amount" :label="__('loans.approved')" />
    <x-field name="form.interest_rate" inputmode="decimal" autocomplete="off" :label="__('loans.rate')" />
    <x-field name="form.reference" :label="__('loans.reference')" maxlength="60" autocomplete="off" />
    @if (($form['kind'] ?? '') === App\Enums\LoanKind::Cc->value)<x-field name="form.end_date" type="date" :label="__('loans.end_date')" />@endif
</div>
<x-field name="form.note" :label="__('money.note')" maxlength="300" />
