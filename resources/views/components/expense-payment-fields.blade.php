{{-- What is paid for a new expense now. Pair with the App\Livewire\Concerns\HasExpenseForm trait. --}}
@props(['form', 'toPay', 'accounts'])
@if (($form['staff_id'] ?? '') !== '')<dl class="rounded-xl bg-brand-dark p-4 text-white"><x-amount :label="__('expenses.to_pay')" :value="$toPay" class="text-xl" /></dl>@endif
<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="form.pay" :label="__('expenses.paid')" :options="['all' => __('expenses.pay_all'), 'part' => __('expenses.pay_part'), 'none' => __('expenses.pay_none')]" wire:model.live="form.pay" />
    @if (($form['pay'] ?? '') === 'part')<x-money-field name="form.paid_now" :label="__('expenses.paid_now')" />@endif
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
</div>
@if (($form['pay'] ?? '') !== 'none')<x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.from_account')" way="out" :amounts="($form['pay'] ?? '') === 'part' ? 'form.paid_now' : []" :fixed="($form['pay'] ?? '') === 'all' ? $toPay : null" />@endif
<x-field name="form.note" :label="__('money.note')" maxlength="300" />
