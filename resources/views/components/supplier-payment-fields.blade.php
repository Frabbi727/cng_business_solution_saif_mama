{{-- Pair with the App\Livewire\Concerns\HasSupplierPaymentForm trait. --}}
@props(['form', 'types', 'suppliers', 'accounts', 'balance' => null])
<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="form.type" :label="__('money.what_kind')" :options="$types" />
    <x-field name="form.supplier_id" :label="__('people.supplier')" :options="$suppliers" wire:model.live="form.supplier_id" />
</div>
@if ($balance !== null)<p class="rounded-lg bg-brand-pale px-4 py-3"><x-party-balance :$balance class="text-xl" /></p>@endif
<div class="grid gap-4 sm:grid-cols-2">
    <x-money-field name="form.amount" :label="__('money.amount')" />
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
</div>
<x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.account')" />
<x-field name="form.note" :label="__('money.note')" maxlength="300" />
