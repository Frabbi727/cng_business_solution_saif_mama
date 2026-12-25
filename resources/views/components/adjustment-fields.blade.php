{{-- The boxes of a stock count or damage. Pair with the App\Livewire\Concerns\PicksOnePart trait. --}}
@props(['form', 'part', 'found', 'search', 'kinds'])
@if ($part)
    <div class="flex items-center justify-between gap-4">
        <div class="min-w-0"><p class="font-semibold break-words">{{ $part->fullName() }}</p><p class="text-sm text-mute">{{ __('parts.in_stock') }}: {{ App\Support\Quantity::format($part->qty_on_hand) }} {{ $part->unit->name }}</p></div>
        <x-button variant="plain" wire:click="changePart">{{ __('settings.change') }}</x-button>
    </div>
@else
    <x-part-picker :$found :$search />
@endif
@error('form.part_id') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
<div class="grid gap-4 sm:grid-cols-3">
    <x-field name="form.kind" :label="__('parts.kind')" :options="$kinds" wire:model.live="form.kind" />
    <x-field name="form.qty" :label="__(($form['kind'] ?? '') === 'damage' ? 'parts.damaged_qty' : 'parts.counted_qty')" inputmode="decimal" autocomplete="off" class="text-xl font-semibold tabular-nums" />
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
</div>
<x-field name="form.note" :label="__('money.note')" maxlength="300" />
