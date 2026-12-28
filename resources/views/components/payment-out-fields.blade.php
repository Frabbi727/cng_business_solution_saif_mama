{{-- An amount paid out on a day. Pair with the App\Livewire\Concerns\HasPaymentLines trait. --}}
@props(['form', 'accounts'])
<div class="grid gap-4 sm:grid-cols-2">
    <x-money-field name="form.amount" :label="__('money.amount')" />
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
</div>
<x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.from_account')" way="out" amounts="form.amount" />
<x-field name="form.note" :label="__('money.note')" maxlength="300" />
