{{-- The boxes of a parts purchase. Pair with the App\Livewire\Concerns\HasPartsPurchaseForm trait. --}}
@props(['form', 'suppliers', 'picked', 'found', 'search', 'accounts', 'totals'])
@php($items = array_values(array_filter((array) ($form['items'] ?? []), 'is_array')))
<div class="grid gap-4 sm:grid-cols-3">
    <x-field name="form.supplier_id" :label="__('people.supplier')" :options="$suppliers" />
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
    <x-field name="form.invoice_no" :label="__('cng.invoice_no')" maxlength="60" autocomplete="off" />
</div>
@foreach ($items as $index => $item)
    @php($part = $picked[(int) (is_string($item['part_id'] ?? null) ? $item['part_id'] : 0)] ?? null)
    <fieldset wire:key="item-{{ $part?->id }}-{{ $index }}" class="flex flex-col gap-3 rounded-xl border border-line p-4">
        <legend class="float-left col-span-full w-full font-semibold break-words">{{ $part?->fullName() ?? __('parts.choose_part') }}</legend>
        <div class="grid grid-cols-2 gap-4">
            <x-field :name="'form.items.'.$index.'.qty'" :label="__('parts.quantity').($part ? ' ('.$part->unit->name.')' : '')" inputmode="decimal" autocomplete="off" class="text-xl font-semibold tabular-nums" wire:model.live.debounce.500ms="form.items.{{ $index }}.qty" />
            <x-money-field :name="'form.items.'.$index.'.total'" :label="__('parts.line_price')" wire:model.live.debounce.500ms="form.items.{{ $index }}.total" />
        </div>
        @php($qty = App\Support\Quantity::parse(App\Support\Typed::text($item['qty'] ?? null)))
        @php($total = App\Support\Money::parse(App\Support\Typed::text($item['total'] ?? null)))
        <div class="flex items-center justify-between gap-4">
            <button type="button" wire:click="removeItem({{ $index }})" class="min-h-control font-medium text-act-pay underline">{{ __('parts.remove_item') }}</button>
            @if ($qty && $total)<p class="text-mute tabular-nums">{{ __('parts.each', ['amount' => App\Support\Money::format(App\Support\Money::share($total, '1', $qty))]) }}</p>@endif
        </div>
        @error('form.items.'.$index.'.part_id') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
    </fieldset>
@endforeach
<x-part-picker :$found :$search />
<x-purchase-money :$form :$accounts :$totals :extra-hint="__('parts.extra_cost_hint')" />
