{{-- The boxes of a CNG sale. Pair with the App\Livewire\Concerns\HasSaleForm trait. --}}
@props(['form', 'unit', 'units', 'customer', 'customers', 'discountTypes', 'isKisti', 'plan', 'terms', 'total', 'accounts', 'canAddCustomer' => true, 'isAvailable' => true])
<fieldset class="flex flex-col gap-3 rounded-xl border border-line p-4">
    <legend class="float-left col-span-full w-full font-semibold">{{ __('menu.cng') }}</legend>
    @if ($unit)
        <div class="flex items-center justify-between gap-4">
            <p class="min-w-0 break-words"><span class="font-semibold">{{ $unit->name() }}</span><span class="block text-sm text-mute">{{ $unit->chassis_no }} / {{ $unit->engine_no }}</span></p>
            <x-button variant="plain" wire:click="changeUnit">{{ __('cng.change') }}</x-button>
        </div>
    @else
        <x-field name="unitSearch" type="search" :label="__('cng.search')" wire:model.live.debounce.300ms="unitSearch" />
        <ul class="divide-y divide-line">
            @forelse ($units as $choice)
                <li wire:key="unit-{{ $choice->id }}"><button type="button" wire:click="chooseUnit({{ $choice->id }})" class="min-h-control w-full py-2 text-left hover:bg-brand-pale"><span class="font-medium">{{ $choice->name() }}</span><span class="block text-sm break-words text-mute">{{ $choice->chassis_no }} / {{ $choice->engine_no }}</span></button></li>
            @empty
                <li class="py-3 text-mute">{{ __('cng.none_in_stock') }}</li>
            @endforelse
        </ul>
    @endif
    @if ($unit && ! $isAvailable && ! $errors->has('form.cng_unit_id')) <p role="alert" class="text-sm font-medium text-act-pay">{{ __('cng.already_sold') }}</p> @endif
    @error('form.cng_unit_id') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
</fieldset>
<x-customer-picker :$form :$customer :$customers :$canAddCustomer />
<div class="grid gap-4 sm:grid-cols-3">
    <x-money-field name="form.sale_price" :label="__('cng.sale_price')" wire:model.live.debounce.500ms="form.sale_price" />
    <x-field name="form.discount_type" :label="__('cng.discount')" :options="$discountTypes" wire:model.live="form.discount_type" />
    @if (($form['discount_type'] ?? '') !== '')
        <x-field name="form.discount_value" :label="$form['discount_type'] === 'percent' ? __('cng.discount_percent') : __('cng.discount_taka')" inputmode="decimal" autocomplete="off" class="text-xl font-semibold tabular-nums" wire:model.live.debounce.500ms="form.discount_value" />
    @endif
</div>
<div class="grid gap-4 sm:grid-cols-2">
    <x-money-field name="form.down_payment" :label="__('cng.down_payment')" :hint="__('cng.down_payment_hint')" wire:model.live.debounce.500ms="form.down_payment" />
    <x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.to_which_account')" way="in" amounts="form.down_payment" />
</div>
@if ($isKisti)
    <section class="overflow-hidden rounded-xl border border-line" aria-labelledby="kisti-title">
        <div class="grid gap-4 p-4 sm:grid-cols-2">
            <h2 id="kisti-title" class="font-semibold sm:col-span-2">{{ __('cng.due_and_kisti') }}</h2>
            @can('owner')
                @if ($plan['canUseRate'])
                    <fieldset class="flex flex-col gap-1 sm:col-span-2">
                        <legend class="mb-1 text-sm font-medium text-mute">{{ __('cng.interest_how') }}</legend>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach (['rate' => __('cng.interest_by_rate'), 'taka' => __('cng.interest_by_taka')] as $value => $label)
                                <label class="flex min-h-control cursor-pointer items-center gap-2 rounded-md border border-field px-3 py-1.5 has-checked:border-brand has-checked:bg-brand-pale has-checked:font-semibold has-checked:text-brand-dark has-focus-visible:outline-2 has-focus-visible:outline-focus">
                                    <input type="radio" name="interest_by" value="{{ $value }}" wire:model.live="form.interest_by" class="accent-brand">{{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif
                @if ($plan['by'] === 'taka')
                    <div wire:key="interest-taka"><x-money-field name="form.interest_total" :label="__('cng.interest_total')" wire:model.live.debounce.500ms="form.interest_total" /></div>
                @else
                    <div wire:key="interest-rate"><x-field name="form.interest_rate" :label="$terms['interest_mode'] === App\Enums\InterestMode::WholeContract ? __('cng.interest_rate_once') : __('cng.interest_rate_yearly')" inputmode="decimal" autocomplete="off" wire:model.live.debounce.500ms="form.interest_rate" /></div>
                @endif
            @else
                @error('form.interest_total') <p role="alert" class="font-medium text-act-pay sm:col-span-2">{{ $message }}</p> @enderror
            @endcan
            <x-field name="form.months" :label="__('cng.months')" inputmode="numeric" autocomplete="off" maxlength="3" wire:model.live.debounce.500ms="form.months" />
            <div class="flex flex-wrap items-end gap-2 sm:col-span-2">
                <div class="w-full max-w-xs"><x-field name="form.first_due_date" type="date" :label="__('cng.first_kisti')" wire:model.live="form.first_due_date" /></div>
                <x-button variant="plain" wire:click="firstKistiThisMonth">{{ __('cng.this_month') }}</x-button>
                <x-button variant="plain" wire:click="firstKistiNextMonth">{{ __('cng.next_month') }}</x-button>
            </div>
        </div>
        <x-interest-plan :$plan :$terms :$total />
    </section>
@endif
<div class="grid gap-4 sm:grid-cols-2">
    @can('owner')<x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />@else @error('form.date') <p role="alert" class="font-medium text-act-pay">{{ $message }}</p> @enderror @endcan
    <x-field name="form.note" :label="__('money.note')" maxlength="300" />
</div>
