{{-- The discount, sums and payment of a parts sale. Pair with the App\Livewire\Concerns\HasPartSaleForm trait, and with TakesSalePayment for a new sale. --}}
@use('App\Support\Money')
@props(['form', 'bill', 'accounts', 'discountTypes', 'chargeTypes', 'due', 'customer' => null, 'isNew' => false, 'change' => '0.00', 'over' => '0.00', 'extra' => '0.00', 'customerAdvance' => '0.00', 'quickCash' => [], 'notes' => []])
@php
    $payments = array_values(array_filter((array) ($form['lines'] ?? []), 'is_array'));
    $charges = array_values(array_filter((array) ($form['charges'] ?? []), 'is_array'));
    $unused = $chargeTypes->where('is_active', true)->except(array_column($charges, 'charge_type_id'));
    $isSplit = count($payments) > 1;
    $discountType = $form['discount_type'] ?? '';
    $usesAdvance = ($form['advance_used'] ?? '') !== '';
    $hasBuyer = $customer || is_array($form['new_customer'] ?? null);
    $needsCustomer = $isNew && $due !== null && Money::compare($due, '0') > 0 && ! $hasBuyer;
@endphp
<div {{ $attributes->class('flex flex-col gap-2.5') }}>
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-2.5">
        <label for="form.discount_type" class="text-mute">{{ __('parts.bill_discount') }}</label>
        <div class="flex gap-2">
            @if ($discountType !== '')
                <input id="form.discount_value" type="text" inputmode="decimal" autocomplete="off" wire:model.live.debounce.500ms="form.discount_value" aria-label="{{ $discountType === 'percent' ? __('cng.discount_percent') : __('cng.discount_taka') }}" @error('form.discount_value') aria-invalid="true" @enderror
                    class="min-h-control w-24 rounded-md border border-field bg-white px-3 text-right tabular-nums">
            @endif
            <select id="form.discount_type" wire:model.live="form.discount_type" class="min-h-control rounded-md border border-field bg-white px-3">
                @foreach ($discountTypes as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
            </select>
        </div>
        @error('form.discount_value') <p role="alert" class="w-full text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
    </div>
    @if ($charges !== [] || $unused->isNotEmpty())
        <div class="flex flex-col gap-2 border-b border-line pb-2.5">
            @foreach ($charges as $index => $charge)
                @php($chargeName = $chargeTypes->get((int) $charge['charge_type_id'])?->name ?? __('parts.choose_charge'))
                <div wire:key="charge-{{ $charge['charge_type_id'] }}">
                    <div class="flex items-center gap-2">
                        <label for="form.charges.{{ $index }}.amount" class="min-w-0 flex-1 break-words text-mute">{{ $chargeName }}</label>
                        <input id="form.charges.{{ $index }}.amount" type="text" inputmode="decimal" autocomplete="off" placeholder="৳" wire:model.live.debounce.500ms="form.charges.{{ $index }}.amount" @error('form.charges.'.$index.'.amount') aria-invalid="true" @enderror
                            class="min-h-control w-28 rounded-md border border-field bg-white px-3 text-right tabular-nums">
                        <x-icon-button icon="close" :label="__('parts.remove_charge', ['name' => $chargeName])" class="text-act-pay" wire:click="removeCharge({{ $index }})" />
                    </div>
                    @error('form.charges.'.$index.'.amount') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
                </div>
            @endforeach
            @if ($unused->isNotEmpty())
                <div class="flex flex-wrap gap-2">
                    @foreach ($unused as $type)
                        <button type="button" wire:key="add-charge-{{ $type->id }}" wire:click="addCharge({{ $type->id }})" class="inline-flex min-h-control items-center gap-1 rounded-md bg-brand-pale px-3 text-sm font-medium text-brand-dark hover:bg-line"><x-icon name="plus" class="size-4" />{{ $type->name }}</button>
                    @endforeach
                </div>
            @endif
        </div>
    @endif
    @unless (Money::isZero($bill['discount_amount'] ?? '0'))
        <p class="flex justify-between gap-4 text-sm text-mute tabular-nums"><span>{{ __('parts.subtotal') }}</span><span>{{ Money::format($bill['subtotal']) }}</span></p>
        <p class="flex justify-between gap-4 text-sm text-mute tabular-nums"><span>{{ __('cng.discount') }}</span><span>−{{ Money::format($bill['discount_amount']) }}</span></p>
    @endunless
    <p class="flex items-baseline justify-between gap-4"><span class="font-semibold">{{ __('parts.total') }}</span><span class="text-3xl font-bold whitespace-nowrap tabular-nums">{{ Money::format($bill['total']) }}</span></p>
    @if ($isNew && ($usesAdvance || ! Money::isZero($customerAdvance)))
        <div class="flex flex-col gap-1">
            <div class="flex items-center justify-between gap-2">
                <p class="text-sm text-mute">{{ __('people.advance_held') }} <span class="font-semibold whitespace-nowrap text-ink tabular-nums">{{ Money::format($customerAdvance) }}</span></p>
                @if ($usesAdvance)
                    <div class="flex items-center gap-2">
                        <input id="form.advance_used" type="text" inputmode="decimal" autocomplete="off" placeholder="৳" wire:model.live.debounce.500ms="form.advance_used" aria-label="{{ __('parts.from_advance') }}" @error('form.advance_used') aria-invalid="true" @enderror
                            class="min-h-control w-28 rounded-md border border-field bg-white px-3 text-right font-semibold tabular-nums">
                        <x-icon-button icon="close" :label="__('parts.remove_advance')" wire:click="removeAdvance" />
                    </div>
                @else
                    <button type="button" wire:click="useAdvance" class="min-h-control rounded-md bg-brand-pale px-3 text-sm font-medium text-brand-dark hover:bg-line">{{ __('parts.use_advance') }}</button>
                @endif
            </div>
        </div>
    @endif
    @if ($isNew) @error('form.advance_used') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror @endif
    @if (! $isNew)
        <div class="grid gap-4 sm:grid-cols-2">
            @if ($usesAdvance || ! Money::isZero($customerAdvance))<x-money-field name="form.advance_used" :label="__('parts.from_advance')" wire:model.live.debounce.500ms="form.advance_used" />@endif
            @if ($hasBuyer)<x-money-field name="form.advance_kept" :label="__('parts.kept_as_advance')" wire:model.live.debounce.500ms="form.advance_kept" />@endif
            <x-money-field name="form.paid_now" :label="__('parts.received_now')" :hint="__('parts.received_now_hint')" wire:model.live.debounce.500ms="form.paid_now" />
            <x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.to_which_account')" notes />
        </div>
    @else
        <div class="flex items-center justify-between gap-2">
            <p class="text-sm font-medium text-mute">{{ __('parts.received_now') }}</p>
            @if (count($payments) < count($accounts))<button type="button" wire:click="splitPayment" class="inline-flex min-h-8 items-center gap-1.5 rounded-md border border-line bg-page px-2.5 text-sm font-medium hover:border-mute pointer-coarse:min-h-control"><x-icon name="swap" class="size-4 text-mute" />{{ __('parts.split_payment') }}</button>@endif
        </div>
        @if ($isSplit)
            @foreach ($payments as $index => $payment)
                <div wire:key="payment-{{ $index }}-{{ count($payments) }}" class="flex flex-wrap items-start gap-2">
                    <select id="form.lines.{{ $index }}.money_account_id" wire:model="form.lines.{{ $index }}.money_account_id" aria-label="{{ __('money.to_which_account') }}" class="min-h-control min-w-32 flex-1 rounded-md border border-field bg-white px-3">
                        @foreach ($accounts as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
                    </select>
                    <input id="form.lines.{{ $index }}.amount" type="text" inputmode="decimal" autocomplete="off" placeholder="৳" wire:model.live.debounce.500ms="form.lines.{{ $index }}.amount" aria-label="{{ __('money.amount') }}" @error('form.lines.'.$index.'.amount') aria-invalid="true" @enderror
                        class="min-h-control w-28 rounded-md border border-field bg-white px-3 text-right font-semibold tabular-nums">
                    <button type="button" wire:click="fillRest({{ $index }})" class="min-h-control rounded-md bg-brand-pale px-3 text-sm font-medium text-brand-dark hover:bg-line">{{ __('parts.fill_rest') }}</button>
                    <input type="text" maxlength="100" autocomplete="off" wire:model="form.lines.{{ $index }}.note" aria-label="{{ __('parts.payment_note') }}" placeholder="{{ __('parts.payment_note') }}" class="min-h-control min-w-32 flex-1 rounded-md border border-field bg-white px-3">
                    <x-icon-button icon="close" :label="__('money.remove_account')" class="text-act-pay! hover:bg-act-pay/10" wire:click="removePayment({{ $index }})" />
                    @foreach (['money_account_id', 'amount'] as $field) @error('form.lines.'.$index.'.'.$field) <p role="alert" class="w-full text-sm font-medium text-act-pay">{{ $message }}</p> @enderror @endforeach
                </div>
            @endforeach
        @else
            <div class="flex items-center gap-2">
                <div class="relative flex-1">
                    <span class="pointer-events-none absolute inset-y-0 left-3 grid place-items-center text-lg text-mute" aria-hidden="true">৳</span>
                    <input id="form.paid_now" type="text" inputmode="decimal" autocomplete="off" placeholder="0" wire:model.live.debounce.500ms="form.paid_now" aria-label="{{ __('parts.received_now') }}" @error('form.paid_now') aria-invalid="true" @enderror
                        class="min-h-12 w-full scroll-mb-80 rounded-lg border border-field bg-white pr-4 pl-9 text-right text-xl font-bold tabular-nums">
                </div>
                <button type="button" wire:click="payAll" title="{{ __('parts.pay_all') }}" class="min-h-control rounded-lg border border-brand/30 bg-brand-pale px-4 font-medium text-brand-dark hover:border-brand">{{ __('parts.exact') }}</button>
            </div>
            @if ($quickCash !== [])
                <div class="flex flex-wrap items-center justify-between gap-2 text-sm tabular-nums">
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($quickCash as $amount)<button type="button" wire:key="cash-{{ $amount }}" wire:click="receive('{{ $amount }}')" class="min-h-7 rounded-full border border-line px-3 font-medium hover:border-brand pointer-coarse:min-h-control">{{ Money::format($amount) }}</button>@endforeach
                    </div>
                    <div class="flex flex-wrap gap-1 max-sm:hidden">
                        @foreach ($notes as $note)<button type="button" wire:key="note-{{ $note }}" wire:click="receiveMore({{ $note }})" class="min-h-7 rounded border border-line bg-page px-2 text-mute hover:border-mute hover:text-ink pointer-coarse:min-h-control">+{{ $note }}</button>@endforeach
                    </div>
                </div>
            @endif
            <div class="flex items-center gap-3">
                <label for="form.lines.0.money_account_id" class="text-sm text-mute">{{ __('parts.deposit_to') }}</label>
                <select id="form.lines.0.money_account_id" wire:model="form.lines.0.money_account_id" class="min-h-control min-w-0 flex-1 rounded-md border border-field bg-white px-3">
                    @foreach ($accounts as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
                </select>
            </div>
            @error('form.lines.0.money_account_id') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
        @endif
        @error('form.paid_now') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
        @error('form.advance_kept') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
        @error('form.lines') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
    @endif
    <div x-data="{ open: @js(! $isNew) }">
        @if ($isNew)<button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" class="flex min-h-8 w-full items-center justify-between text-sm text-mute hover:text-ink pointer-coarse:min-h-control">{{ __('money.note') }}<x-icon name="chevron" class="size-4 rotate-90" /></button>@endif
        <div x-show="open" x-cloak class="grid gap-3 sm:grid-cols-2">
            @if (! $isNew) @can('owner')<x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" wire:model.live="form.date" />@endcan @endif
            <x-field name="form.note" :label="__('money.note')" maxlength="300" />
            @if ($isNew && ! $isSplit)<x-field name="form.lines.0.note" :label="__('parts.payment_note')" maxlength="100" autocomplete="off" />@endif
        </div>
        @error('form.note')<span wire:key="open-notes" x-init="open = true" hidden></span>@enderror
    </div>
    <div aria-live="polite" class="flex flex-col gap-2">
        @if ($isNew && $hasBuyer && ! $usesAdvance && ! Money::isZero($extra))
            <label class="flex min-h-control cursor-pointer items-center gap-3 rounded-lg border border-line px-4 py-2 font-medium">
                <input type="checkbox" wire:model.live="form.keep_change" class="size-5 accent-brand">
                <span class="flex-1">{{ __('parts.keep_as_advance') }}</span>
                @if (($form['keep_change'] ?? false) === true)<span class="text-xl font-bold whitespace-nowrap text-brand-dark tabular-nums">{{ Money::format($extra) }}</span>@endif
            </label>
        @endif
        @if (! Money::isZero($over))
            <p class="rounded-lg border border-act-pay/30 bg-act-pay/5 px-4 py-2 font-medium text-act-pay">{{ __('parts.split_over', ['amount' => Money::format($over)]) }}</p>
        @elseif (! Money::isZero($change))
            <p class="flex items-center justify-between gap-4 rounded-lg border border-brand/30 bg-brand-pale px-4 py-2 text-brand-dark"><span class="font-medium">{{ __('parts.give_back_change') }}</span><span class="text-2xl font-bold whitespace-nowrap tabular-nums">{{ Money::format($change) }}</span></p>
        @elseif ($due !== null && Money::compare($due, '0') > 0)
            <p class="flex items-center justify-between gap-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-amber-800"><span class="font-medium">{{ __('parts.due') }}</span><span class="text-2xl font-bold whitespace-nowrap tabular-nums">{{ Money::format($due) }}</span></p>
        @endif
        @if ($needsCustomer)<p class="rounded-md border border-act-pay/30 bg-act-pay/5 px-3 py-1.5 text-sm text-act-pay">{{ __('parts.baki_needs_customer') }}</p>@endif
    </div>
    {{ $slot }}
</div>
