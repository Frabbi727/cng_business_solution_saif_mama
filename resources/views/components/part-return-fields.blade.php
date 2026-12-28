{{-- The boxes of a parts return. Pair with the App\Livewire\Concerns\HasPartReturnForm trait. --}}
@props(['form', 'sale', 'picked', 'found', 'search', 'returned', 'value', 'refund', 'accounts', 'earlierPrices' => []])
@php($items = array_values(array_filter((array) ($form['items'] ?? []), 'is_array')))
@foreach ($items as $index => $item)
    @php($part = $picked[(int) (is_string($item['part_id'] ?? null) ? $item['part_id'] : 0)] ?? null)
    @php($line = $part ? $sale?->items->firstWhere('part_id', $part->id) : null)
    <fieldset wire:key="item-{{ $part?->id }}" class="grid grid-cols-2 gap-4 rounded-xl border border-line p-4 sm:grid-cols-3">
        <legend class="float-left col-span-full w-full font-semibold break-words">{{ $part?->fullName() ?? __('parts.choose_part') }}</legend>
        <x-field :name="'form.items.'.$index.'.qty'" :label="__('parts.quantity').($part ? ' ('.$part->unit->name.')' : '')" :hint="$line ? __('parts.can_return', ['left' => App\Support\Quantity::format(bcsub($line->qty, $returned[$part->id] ?? '0', 3))]) : null" inputmode="decimal" autocomplete="off" class="text-xl font-semibold tabular-nums" wire:model.live.debounce.500ms="form.items.{{ $index }}.qty" />
        <x-money-field :name="'form.items.'.$index.'.value'" :label="__('parts.return_value')" :hint="$part && ($earlierPrices[$part->id] ?? '') !== '' ? __('parts.earlier_prices', ['prices' => $earlierPrices[$part->id]]) : null" wire:model.live.debounce.500ms="form.items.{{ $index }}.value" />
        <x-field :name="'form.items.'.$index.'.back_to_stock'" :label="__('parts.goods')" :options="['1' => __('parts.back_to_stock'), '0' => __('parts.damaged')]" class="col-span-2 sm:col-span-1" />
        @error('form.items.'.$index.'.part_id') <p role="alert" class="col-span-full text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
        @if ($sale === null)<button type="button" wire:click="removeItem({{ $index }})" class="col-span-full min-h-control justify-self-start font-medium text-act-pay underline">{{ __('parts.remove_item') }}</button>@endif
    </fieldset>
@endforeach
@if ($sale === null)
    <x-part-picker :$found :$search price />
@else
    @error('form.items') <p role="alert" class="font-medium text-act-pay">{{ $message }}</p> @enderror
@endif
<dl class="grid grid-cols-2 gap-4 rounded-xl bg-brand-pale p-4 text-brand-dark">
    <x-amount :label="__('parts.return_value')" :$value class="text-xl" />
    <x-amount :label="__('parts.give_back')" :value="$refund" class="text-xl" />
</dl>
@unless (App\Support\Money::isZero($refund))<x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.from_account')" way="out" :fixed="$refund" />@endunless
<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
    <x-field name="form.note" :label="__('money.note')" maxlength="300" />
</div>
