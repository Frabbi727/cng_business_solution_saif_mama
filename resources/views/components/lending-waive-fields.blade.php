{{-- The boxes for the part of a lending that is let go. --}}
<x-money-field name="form.amount" :label="__('money.amount')" lead wire:model.live.debounce.500ms="form.amount" />
<p class="text-sm text-mute">{{ __('loans.lending_waived_hint') }}</p>
<div class="grid items-start gap-4 sm:grid-cols-2">
    <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
    <x-field name="form.note" :label="__('money.note')" maxlength="300" />
</div>
