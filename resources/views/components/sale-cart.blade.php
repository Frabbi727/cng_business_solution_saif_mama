{{-- The customer and the products of a parts sale. Its payment is in sale-payment. Pair with the App\Livewire\Concerns\HasPartSaleForm trait, and with TakesSalePayment for a new sale. --}}
@use('App\Support\Money')
@use('App\Support\Quantity')
@props(['form', 'picked', 'bill', 'customer', 'customers', 'discountTypes', 'isNew' => false, 'belowCost' => [], 'customerDue' => null, 'customerDues' => []])
@php
    $items = array_values(array_filter((array) ($form['items'] ?? []), 'is_array'));
    $isToday = ($form['date'] ?? null) === today()->toDateString();
    $isAdding = is_array($form['new_customer'] ?? null);
@endphp
<div {{ $attributes->class('flex flex-col gap-3') }}>
    <div x-data="{ open: false }" x-on:pick-customer.window="open = true; $nextTick(() => $root.querySelector('input')?.focus())">
        @if ($customer)
            <div class="flex flex-wrap items-center gap-2.5">
                <x-icon name="person" class="size-4.5 text-mute" />
                <p class="min-w-0 flex-1 leading-snug break-words"><span class="font-medium">{{ $customer->name }}</span>
                    <span class="block text-sm text-mute">{{ $customer->phone }}
                        @if ($customerDue !== null && Money::compare($customerDue, '0') > 0)<span class="font-medium text-act-pay">{{ __('parts.owes_now', ['amount' => Money::format($customerDue)]) }}</span>@endif</span></p>
                <x-icon-button icon="close" :label="__('cng.change')" wire:click="changeCustomer" />
                {{ $slot }}
            </div>
            @error('form.customer_id') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
        @else
            <div class="flex flex-wrap gap-2">
                <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" title="{{ __('parts.choose_customer') }}"
                    class="flex min-h-control min-w-0 flex-1 items-center gap-2.5 rounded-md max-sm:basis-[calc(100%-4rem)] border border-line px-3 text-left hover:bg-page">
                    <x-icon name="person" class="size-4.5 text-mute" /><span class="flex-1">{{ __('parts.walk_in') }}</span>
                    <span class="sr-only">{{ __('parts.choose_customer') }}</span><x-icon name="chevron" class="size-4 rotate-90 text-mute" />
                </button>
                @if ($isNew)<x-icon-button icon="plus" :label="__('people.add_customer')" class="border border-line" wire:click="startCustomer" x-on:click="open = true" />@endif
                {{ $slot }}
            </div>
            <div x-show="open" x-cloak class="mt-2">
                <x-customer-picker :$form :$customer :$customers :can-add-customer="$isNew" :dues="$customerDues" bare />
            </div>
            {{-- Opens the box when something in it needs attention. --}}
            @if ($isAdding || $errors->has('form.customer_id'))<span wire:key="open-customer" x-init="open = true" hidden></span>@endif
        @endif
    </div>
    @if ($isNew) @error('form.date') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror @endif
    @error('form.items') <p role="alert" class="font-medium text-act-pay">{{ $message }}</p> @enderror
    @if ($items === [])
        <x-empty>{{ __('parts.cart_empty') }}</x-empty>
    @else
        <ul class="divide-y divide-line border-t border-line">
            @foreach ($items as $index => $item)
                @php
                    $part = $picked[(int) (is_string($item['part_id'] ?? null) ? $item['part_id'] : 0)] ?? null;
                    $row = $bill['items'][$index] ?? null;
                    $name = $part?->fullName() ?? __('parts.choose_part');
                    $path = 'form.items.'.$index;
                    $isShort = $isNew && $isToday && $part && $row && bccomp($row['qty'], $part->qty_on_hand, 3) > 0;
                @endphp
                <li wire:key="item-{{ $part?->id }}-{{ $index }}" x-data="{ open: false }" class="flex flex-col gap-1.5 py-2.5">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1.5">
                        <div class="min-w-32 flex-1 max-sm:basis-full">
                            <p class="leading-snug font-medium break-words">{{ $name }}</p>
                            <p class="text-sm text-mute tabular-nums">{{ $row ? Money::format($row['unit_price']) : '–' }} / {{ $part?->unit->name }}</p>
                        </div>
                        <div class="flex items-center divide-x divide-line rounded-md border border-line bg-white">
                            @if ($isNew)<button type="button" wire:click="changeQty({{ $index }}, -1)" aria-label="{{ __('parts.one_less') }}: {{ $name }}" class="grid size-8 place-items-center rounded-l-md hover:bg-page pointer-coarse:size-control"><x-icon name="minus" class="size-4" /></button>@endif
                            <input id="{{ $path }}.qty" type="text" inputmode="decimal" autocomplete="off" wire:model.live.debounce.500ms="{{ $path }}.qty" aria-label="{{ __('parts.quantity') }}: {{ $name }}" @error($path.'.qty') aria-invalid="true" aria-describedby="{{ $path }}.qty-error" @enderror
                                class="h-8 w-11 bg-transparent text-center font-medium tabular-nums pointer-coarse:h-control">
                            @if ($isNew)<button type="button" wire:click="changeQty({{ $index }}, 1)" aria-label="{{ __('parts.one_more') }}: {{ $name }}" class="grid size-8 place-items-center rounded-r-md hover:bg-page pointer-coarse:size-control"><x-icon name="plus" class="size-4" /></button>@endif
                        </div>
                        <p class="ml-auto min-w-20 text-right font-semibold whitespace-nowrap tabular-nums">{{ $row ? Money::format(Money::add($row['line_total'], $row['bill_discount_share'])) : '–' }}</p>
                        <div class="-mr-2 flex">
                            <x-icon-button icon="more" :label="__('parts.price_and_discount').': '.$name" class="size-8 pointer-coarse:size-control" x-on:click="open = ! open" x-bind:aria-expanded="open" />
                            <x-icon-button icon="close" :label="__('parts.remove_item').': '.$name" class="size-8 text-act-pay! hover:bg-act-pay/10 pointer-coarse:size-control" wire:click="removeItem({{ $index }})" />
                        </div>
                    </div>
                    @if ($row && ! Money::isZero($row['discount_amount'] ?? '0'))<p class="text-sm font-medium text-brand-dark tabular-nums">{{ __('cng.discount') }}: −{{ Money::format($row['discount_amount']) }}</p>@endif
                    @if ($errors->has($path.'.qty'))<p id="{{ $path }}.qty-error" role="alert" class="text-sm font-medium text-act-pay">{{ $errors->first($path.'.qty') }}</p>
                    @elseif ($isShort)<p class="text-sm font-medium text-act-pay">{{ __('parts.not_enough', ['left' => Quantity::format($part->qty_on_hand)]) }}</p>@endif
                    @isset($belowCost[$index])<p class="text-sm font-medium text-act-owner">{{ __('parts.below_cost_by', ['amount' => Money::format($belowCost[$index])]) }}</p>@endisset
                    @error($path.'.part_id') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
                    <div x-show="open" x-cloak class="grid grid-cols-2 gap-3 rounded-md bg-page p-3">
                        <x-money-field :name="$path.'.unit_price'" :label="__('parts.unit_price')" wire:model.live.debounce.500ms="{{ $path }}.unit_price" />
                        <x-field :name="$path.'.discount_type'" :label="__('cng.discount')" :options="$discountTypes" wire:model.live="{{ $path }}.discount_type" />
                        @if (($item['discount_type'] ?? '') !== '')
                            <x-field :name="$path.'.discount_value'" :label="$item['discount_type'] === 'percent' ? __('cng.discount_percent') : __('cng.discount_taka')" inputmode="decimal" autocomplete="off" class="font-semibold tabular-nums" wire:model.live.debounce.500ms="{{ $path }}.discount_value" />
                        @endif
                    </div>
                    @if ($errors->hasAny([$path.'.unit_price', $path.'.discount_value']))<span wire:key="open-price-{{ $index }}" x-init="open = true" hidden></span>@endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
