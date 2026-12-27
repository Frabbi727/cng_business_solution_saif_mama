{{-- Pair with the App\Livewire\Concerns\HasSupplierPaymentForm trait. --}}
@props(['form', 'suppliers', 'accounts', 'supplier' => null, 'balance' => null])
@use('App\Enums\SupplierPaymentType')
<x-money-direction name="form.type" :label="__('money.what_kind')"
    :out="[SupplierPaymentType::Paid->value => SupplierPaymentType::Paid->label()]" :in="[SupplierPaymentType::Refunded->value => SupplierPaymentType::Refunded->label()]" />
<div class="flex flex-col gap-2">
    <x-field name="form.supplier_id" :label="__('people.supplier')" :options="$suppliers" wire:model.live="form.supplier_id" />
    @if ($supplier && $balance !== null)
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 rounded-lg bg-page px-4 py-3">
            <p class="min-w-0"><a href="{{ route('people.suppliers.show', $supplier) }}" class="font-semibold break-words hover:text-brand-dark hover:underline">{{ $supplier->name }}</a><span class="block text-sm text-mute">{{ $supplier->phone }}</span></p>
            <p><x-party-balance :$balance class="text-xl" /></p>
        </div>
    @endif
</div>
<x-money-field name="form.amount" :label="__('money.amount')" lead />
<x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="($form['type'] ?? null) === SupplierPaymentType::Refunded->value ? __('money.to_which_account') : __('money.from_which_account')" :way="($form['type'] ?? null) === SupplierPaymentType::Refunded->value ? 'in' : 'out'" amounts="form.amount" />
<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
    <x-field name="form.note" :label="__('money.note')" maxlength="300" />
</div>
