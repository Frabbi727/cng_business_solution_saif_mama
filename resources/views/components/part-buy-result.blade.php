{{-- What the purchase does to stock, cost and profit, and the choice of the selling price. --}}
@props(['part', 'about'])
@php
    use App\Enums\PriceMode;
    use App\Support\Money;
    use App\Support\Quantity;

    $after = $about['after'];
    $unit = $part->unit->name;
    $cost = $part->averageCost();
    $profit = fn (?string $price, ?string $cost): ?string => $price === null || $cost === null ? null : Money::sub($price, $cost);
    $before = $profit($part->sale_price, $cost);
    $now = $profit($about['price'], $after['average'] ?? null);
    $isLoss = $now !== null && str_starts_with($now, '-');
    $named = fn (string $profit): string => str_starts_with($profit, '-') ? __('parts.loss').' '.Money::format(ltrim($profit, '-')) : Money::format($profit);
@endphp
<section class="rounded-lg bg-brand-dark text-white" aria-live="polite">
    <h2 class="flex items-center gap-2.5 px-4 pt-3.5 text-lg font-semibold"><x-icon name="swap" />{{ __('parts.after_purchase') }}</h2>
    @if ($about['hasLater'])
        <p class="px-4 pt-2 pb-4">{{ __('parts.after_unknown') }}</p>
    @else
        <dl class="flex flex-col gap-3 px-4 pt-2 pb-4">
            <x-before-after :label="__('parts.average_cost')" :before="$cost === null ? '—' : Money::format($cost)" :after="$after ? Money::format($after['average']) : null" large />
            <div class="grid grid-cols-2 gap-4 border-t border-white/25 pt-3">
                <x-before-after :label="__('parts.in_stock').' ('.$unit.')'" :before="Quantity::format($part->qty_on_hand)" :after="$after ? Quantity::format($after['qty']) : null" />
                <x-before-after :label="__('parts.profit_each')" :before="$before === null ? '—' : $named($before)" :after="$now === null ? null : $named($now)" :bad="$isLoss" />
            </div>
        </dl>
    @endif
</section>
@foreach ($about['warnings'] as $key => $warning)
    <p wire:key="warning-{{ $key }}" role="status" @class(['rounded-md px-3 py-2 font-medium', 'bg-act-pay text-white' => $isLoss && $loop->first, 'bg-sun text-sun-ink' => ! ($isLoss && $loop->first)])>{{ $warning }}</p>
@endforeach
<x-buy-section tone="price" icon="tag" :title="$after ? __('parts.price_for_all', ['qty' => Quantity::format($after['qty']).' '.$unit]) : __('parts.sale_price')">
    <fieldset class="flex flex-col gap-2">
        <legend class="sr-only">{{ __('parts.sale_price') }}</legend>
        @foreach ($about['prices'] as $value => $price)
            @php($mode = PriceMode::from($value))
            <x-price-option :$mode :chosen="$about['mode'] === $mode" :$price :profit="$profit($price, $after['average'] ?? null)" wire:key="price-{{ $value }}"
                :label="$mode->label(Money::format($part->sale_price))">
                @if ($mode !== PriceMode::Keep)
                    <x-field :name="'form.price.'.$value" :label="$mode->label()" inputmode="decimal" autocomplete="off" :placeholder="$mode === PriceMode::Percent ? '%' : '৳'"
                        class="text-xl font-semibold tabular-nums" wire:model.live.debounce.500ms="form.price.{{ $value }}" />
                @endif
            </x-price-option>
        @endforeach
        @if (! array_key_exists($about['mode']->value, $about['prices']))
            @error('form.price.'.$about['mode']->value) <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
        @endif
    </fieldset>
</x-buy-section>
