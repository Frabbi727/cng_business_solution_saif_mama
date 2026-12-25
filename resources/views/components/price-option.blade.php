{{-- One way to set the selling price, with what it comes to. The slot holds its box, shown once it is chosen. --}}
@props(['mode', 'label', 'chosen' => false, 'price' => null, 'profit' => null])
<div {{ $attributes->class(['rounded-md border', 'border-act-sell bg-act-sell/10' => $chosen, 'border-line bg-white hover:border-act-sell' => ! $chosen]) }}>
    <label class="flex min-h-control cursor-pointer items-center gap-3 px-3 py-2">
        <input type="radio" name="price-mode" value="{{ $mode->value }}" wire:model.live="form.price.mode" class="size-4.5 shrink-0 accent-act-sell" @checked($chosen)>
        <span @class(['min-w-0 flex-1', 'font-semibold' => $chosen])>{{ $label }}</span>
        <span class="text-right tabular-nums">
            <span @class(['block whitespace-nowrap', 'text-2xl font-bold' => $chosen, 'font-medium' => ! $chosen])>{{ $price === null ? '—' : App\Support\Money::format($price) }}</span>
            @if ($profit !== null)
                @php($isLoss = str_starts_with($profit, '-'))
                <span @class(['block text-sm', 'font-semibold text-act-pay' => $isLoss, 'text-brand-dark' => ! $isLoss])>{{ __($isLoss ? 'parts.loss' : 'parts.profit') }} {{ App\Support\Money::format(ltrim($profit, '-')) }}</span>
            @endif
        </span>
    </label>
    @if ($chosen && $slot->isNotEmpty())<div class="px-3 pb-3">{{ $slot }}</div>@endif
</div>
