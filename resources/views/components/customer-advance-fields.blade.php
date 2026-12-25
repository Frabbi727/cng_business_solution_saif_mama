{{-- An advance received from a customer or given back. Pair with the App\Livewire\Concerns\HasPaymentLines trait. --}}
@props(['form', 'accounts', 'type'])
<div class="grid gap-4 sm:grid-cols-2">
    <x-money-field name="form.amount" :label="__('money.amount')" />
    @can('owner')<x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />@else @error('form.date') <p role="alert" class="font-medium text-act-pay">{{ $message }}</p> @enderror @endcan
</div>
<x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="$type === App\Enums\CustomerAdvanceType::Received ? __('money.to_which_account') : __('money.from_account')" />
<x-field name="form.note" :label="__('money.note')" maxlength="300" />
