{{-- Chooses or adds the customer of a sale. Pair with the App\Livewire\Concerns\PicksCustomer trait. --}}
@props(['form', 'customer', 'customers', 'canAddCustomer' => true, 'hint' => null, 'bare' => false, 'dues' => [], 'searched' => false])
<fieldset @class(['flex flex-col gap-3', 'rounded-lg border border-line p-4' => ! $bare])>
    <legend class="{{ $bare ? 'sr-only' : 'float-left w-full font-semibold' }}">{{ __('people.customer') }}</legend>
    @if ($customer)
        <div class="flex items-center justify-between gap-4">
            <p class="min-w-0 break-words"><span class="font-semibold">{{ $customer->name }}</span><span class="block text-sm text-mute">{{ $customer->phone }}</span></p>
            <x-button variant="plain" wire:click="changeCustomer">{{ __('cng.change') }}</x-button>
        </div>
    @elseif (is_array($form['new_customer'] ?? null))
        <x-customer-fields prefix="form.new_customer" />
        <div><x-button variant="plain" wire:click="changeCustomer">{{ __('people.choose_old_customer') }}</x-button></div>
    @else
        @if ($hint)<p class="text-sm text-mute">{{ $hint }}</p>@endif
        <x-field name="customerSearch" type="search" :label="__('people.search_customer')" wire:model.live.debounce.300ms="customerSearch" />
        <ul class="divide-y divide-line">
            @foreach ($customers as $choice)
                <li wire:key="customer-{{ $choice->id }}"><button type="button" wire:click="chooseCustomer({{ $choice->id }})" class="min-h-control w-full py-2 text-left hover:bg-brand-pale"><span class="font-medium">{{ $choice->name }}</span><span class="block text-sm break-words text-mute">{{ $choice->phone }}</span>@if (App\Support\Money::compare($dues[$choice->id] ?? '0', '0') > 0)<span class="block text-sm font-medium text-act-pay">{{ __('parts.owes_now', ['amount' => App\Support\Money::format($dues[$choice->id])]) }}</span>@endif</button></li>
            @endforeach
        </ul>
        @if ($searched && $customers->isEmpty())<x-empty icon="search">{{ __('people.no_customer_found') }}</x-empty>@endif
        @if ($canAddCustomer)<div><x-button variant="plain" wire:click="startCustomer">{{ __('people.add_customer') }}</x-button></div>@endif
    @endif
    @error('form.customer_id') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
</fieldset>
