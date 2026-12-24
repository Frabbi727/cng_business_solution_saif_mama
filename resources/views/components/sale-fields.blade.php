{{-- The boxes of a CNG sale. Pair with the App\Livewire\Concerns\HasSaleForm trait. --}}
@props(['form', 'unit', 'units', 'customer', 'customers', 'discountTypes', 'terms', 'total', 'kisti', 'isKisti', 'accounts', 'canAddCustomer' => true])
<fieldset class="flex flex-col gap-3 rounded-xl border border-line p-4">
    <legend class="px-2 font-semibold">{{ __('menu.cng') }}</legend>
    @if ($unit)
        <div class="flex items-center justify-between gap-4">
            <p class="min-w-0 break-words"><span class="font-semibold">{{ $unit->name() }}</span><span class="block text-sm text-mute">{{ $unit->chassis_no }} / {{ $unit->engine_no }}</span></p>
            <x-button variant="plain" wire:click="changeUnit">{{ __('cng.change') }}</x-button>
        </div>
    @else
        <x-field name="unitSearch" type="search" :label="__('cng.search')" wire:model.live.debounce.300ms="unitSearch" />
        <ul class="divide-y divide-line">
            @forelse ($units as $choice)
                <li wire:key="unit-{{ $choice->id }}"><button type="button" wire:click="chooseUnit({{ $choice->id }})" class="min-h-11 w-full py-2 text-left hover:bg-brand-pale"><span class="font-medium">{{ $choice->name() }}</span><span class="block text-sm break-words text-mute">{{ $choice->chassis_no }} / {{ $choice->engine_no }}</span></button></li>
            @empty
                <li class="py-3 text-mute">{{ __('cng.none_in_stock') }}</li>
            @endforelse
        </ul>
    @endif
    @error('form.cng_unit_id') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
</fieldset>
<fieldset class="flex flex-col gap-3 rounded-xl border border-line p-4">
    <legend class="px-2 font-semibold">{{ __('people.customer') }}</legend>
    @if ($customer)
        <div class="flex items-center justify-between gap-4">
            <p class="min-w-0 break-words"><span class="font-semibold">{{ $customer->name }}</span><span class="block text-sm text-mute">{{ $customer->phone }}</span></p>
            <x-button variant="plain" wire:click="changeCustomer">{{ __('cng.change') }}</x-button>
        </div>
    @elseif (is_array($form['new_customer'] ?? null))
        <x-customer-fields prefix="form.new_customer" />
        <div><x-button variant="plain" wire:click="changeCustomer">{{ __('people.choose_old_customer') }}</x-button></div>
    @else
        <x-field name="customerSearch" type="search" :label="__('people.search_customer')" wire:model.live.debounce.300ms="customerSearch" />
        <ul class="divide-y divide-line">
            @foreach ($customers as $choice)
                <li wire:key="customer-{{ $choice->id }}"><button type="button" wire:click="chooseCustomer({{ $choice->id }})" class="min-h-11 w-full py-2 text-left hover:bg-brand-pale"><span class="font-medium">{{ $choice->name }}</span><span class="block text-sm break-words text-mute">{{ $choice->phone }}</span></button></li>
            @endforeach
        </ul>
        @if ($canAddCustomer)<div><x-button variant="plain" wire:click="startCustomer">{{ __('people.add_customer') }}</x-button></div>@endif
    @endif
    @error('form.customer_id') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
</fieldset>
<div class="grid gap-4 sm:grid-cols-3">
    <x-money-field name="form.sale_price" :label="__('cng.sale_price')" wire:model.live.debounce.500ms="form.sale_price" />
    <x-field name="form.discount_type" :label="__('cng.discount')" :options="$discountTypes" wire:model.live="form.discount_type" />
    @if (($form['discount_type'] ?? '') !== '')
        <x-field name="form.discount_value" :label="$form['discount_type'] === 'percent' ? __('cng.discount_percent') : __('cng.discount_taka')" inputmode="decimal" autocomplete="off" class="text-xl font-semibold tabular-nums" wire:model.live.debounce.500ms="form.discount_value" />
    @endif
</div>
<div class="grid gap-4 sm:grid-cols-2">
    <x-money-field name="form.down_payment" :label="__('cng.down_payment')" :hint="__('cng.down_payment_hint')" wire:model.live.debounce.500ms="form.down_payment" />
    <x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.to_which_account')" />
</div>
@if ($isKisti)
    <div class="grid gap-4 rounded-xl border border-line p-4 sm:grid-cols-3">
        <x-field name="form.months" :label="__('cng.months')" inputmode="numeric" autocomplete="off" maxlength="3" wire:model.live.debounce.500ms="form.months" />
        @can('owner')
            <x-field name="form.interest_rate" :label="__('cng.interest_rate')" inputmode="decimal" autocomplete="off" wire:model.live.debounce.500ms="form.interest_rate" />
            <x-field name="form.interest_total" :label="__('cng.interest_total')" :hint="__('cng.interest_hint')" inputmode="decimal" autocomplete="off" placeholder="৳" wire:model.live.debounce.500ms="form.interest_total" />
        @else
            @error('form.interest_total') <p role="alert" class="font-medium text-act-pay sm:col-span-2">{{ $message }}</p> @enderror
        @endcan
        <div class="flex flex-col gap-2 sm:col-span-3">
            <x-field name="form.first_due_date" type="date" :label="__('cng.first_kisti')" class="max-w-xs" />
            <div class="flex flex-wrap gap-2">
                <x-button variant="plain" wire:click="firstKistiThisMonth">{{ __('cng.this_month') }}</x-button>
                <x-button variant="plain" wire:click="firstKistiNextMonth">{{ __('cng.next_month') }}</x-button>
            </div>
        </div>
    </div>
@endif
<div class="grid gap-4 sm:grid-cols-2">
    @can('owner')<x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />@else @error('form.date') <p role="alert" class="font-medium text-act-pay">{{ $message }}</p> @enderror @endcan
    <x-field name="form.note" :label="__('money.note')" maxlength="300" />
</div>
@if ($terms['principal'] !== null && ! str_starts_with($terms['principal'], '-'))
    <dl class="grid grid-cols-2 gap-4 rounded-xl bg-brand-dark p-4 text-white sm:grid-cols-4">
        @unless (App\Support\Money::isZero($terms['discount_amount']))<x-amount :label="__('cng.discount')" :value="$terms['discount_amount']" />@endunless
        <x-amount :label="__('cng.principal')" :value="$terms['principal']" />
        @if ($isKisti && $total !== null)
            <x-amount :label="__('cng.interest')" :value="$terms['interest_total']" />
            <x-amount :label="__('cng.total_payable')" :value="$total" class="text-xl" />
            @if ($kisti !== null)<x-amount :label="__('cng.monthly_kisti')" :value="$kisti" class="text-xl" />@endif
        @endif
    </dl>
@endif
