{{-- The money accounts of one payment. With way (in or out) it shows what they hold afterwards, from the amounts (boxes) or a fixed amount. Pair with the App\Livewire\Concerns\HasPaymentLines trait. --}}
@props(['field', 'lines', 'accounts', 'label', 'notes' => false, 'way' => null, 'amounts' => [], 'fixed' => null])
@php($rows = array_values(array_filter((array) $lines, 'is_array')))
<fieldset {{ $attributes->class('flex flex-col gap-3') }}>
    <legend class="sr-only">{{ $label }}</legend>
    @foreach ($rows as $index => $line)
        <div wire:key="{{ $field }}-{{ $index }}-{{ count($rows) }}" class="flex flex-wrap items-end gap-2">
            <div class="w-full min-w-0"><x-field :name="'form.'.$field.'.'.$index.'.money_account_id'" :label="$label" :options="$accounts" /></div>
            @if (count($rows) > 1)
                <div class="min-w-0 flex-1"><x-field :name="'form.'.$field.'.'.$index.'.amount'" :label="__('money.amount')" inputmode="decimal" autocomplete="off" placeholder="৳" class="tabular-nums" /></div>
                <button type="button" wire:click="removeLine('{{ $field }}', {{ $index }})" class="min-h-control min-w-11 rounded-md border border-line px-3 text-act-pay hover:border-act-pay" aria-label="{{ __('money.remove_account') }}">×</button>
            @endif
        </div>
        @if ($notes)<x-field :name="'form.'.$field.'.'.$index.'.note'" :label="__('parts.payment_note')" maxlength="100" autocomplete="off" />@endif
    @endforeach
    @error('form.'.$field) <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
    @if (count($rows) < count($accounts))
        <button type="button" wire:click="addLine('{{ $field }}')" class="min-h-control self-start font-medium text-brand-dark hover:underline">{{ __('money.add_another_account') }}</button>
    @endif
    @if ($way)<x-balance-after :parts="[['out' => $way === 'out', 'lines' => 'form.'.$field, 'amounts' => (array) $amounts, 'fixed' => $fixed]]" />@endif
</fieldset>
