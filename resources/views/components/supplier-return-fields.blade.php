{{-- The boxes for giving products back to a supplier. Pair with the App\Livewire\Concerns\HasSupplierReturnForm trait. --}}
@props(['form', 'suppliers', 'balance', 'picked', 'found', 'search', 'value', 'accounts'])
@php($items = array_values(array_filter((array) ($form['items'] ?? []), 'is_array')))
<div class="grid items-start gap-4 sm:grid-cols-2">
    <div>
        <x-field name="form.supplier_id" :label="__('people.supplier')" :options="$suppliers" wire:model.live="form.supplier_id" />
        @if ($balance !== null)<x-party-balance :$balance class="mt-1" />@endif
    </div>
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
</div>
<x-part-picker :$found :$search />
@if ($items !== [])
    <ul class="divide-y divide-line rounded-lg border border-line">
        @foreach ($items as $index => $item)
            @php($part = $picked[(int) (is_string($item['part_id'] ?? null) ? $item['part_id'] : 0)] ?? null)
            <li wire:key="item-{{ $part?->id }}-{{ $index }}" class="grid grid-cols-2 items-start gap-x-4 gap-y-2 p-4 sm:grid-cols-[minmax(0,1fr)_9rem_11rem_auto]">
                <div class="min-w-0 max-sm:col-span-2">
                    <p class="font-medium break-words">{{ $part?->fullName() ?? __('parts.choose_part') }}</p>
                    @if ($part)<p class="text-sm text-mute tabular-nums">{{ __('parts.in_stock') }}: {{ App\Support\Quantity::format($part->qty_on_hand) }} {{ $part->unit->name }}</p>@endif
                    @error('form.items.'.$index.'.part_id') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
                </div>
                <x-field :name="'form.items.'.$index.'.qty'" :label="__('parts.quantity')" inputmode="decimal" autocomplete="off" class="tabular-nums" wire:model.live.debounce.500ms="form.items.{{ $index }}.qty" />
                <x-money-field :name="'form.items.'.$index.'.value'" :label="__('parts.supplier_value')" wire:model.live.debounce.500ms="form.items.{{ $index }}.value" />
                <x-icon-button icon="close" :label="__('parts.remove_item')" class="text-act-pay sm:mt-6 max-sm:col-span-2 max-sm:justify-self-end" wire:click="removeItem({{ $index }})" />
            </li>
        @endforeach
    </ul>
@endif
<dl class="flex items-baseline justify-between gap-4 border-y border-line py-3"><dt class="font-semibold">{{ __('parts.total') }}</dt><dd class="text-2xl font-bold tabular-nums">{{ App\Support\Money::format($value) }}</dd></dl>
<x-money-field name="form.refund" :label="__('parts.supplier_refund')" :hint="__('parts.supplier_refund_hint')" />
<x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.to_account')" way="in" amounts="form.refund" />
<x-field name="form.note" :label="__('money.note')" maxlength="300" />
