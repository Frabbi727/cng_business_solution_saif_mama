{{-- Search a product and add it to the list. Pair with the App\Livewire\Concerns\PicksParts trait. --}}
@props(['found', 'search', 'price' => false])
<div {{ $attributes->class('flex flex-col gap-2') }}>
    <x-field name="partSearch" type="search" :label="__('parts.add_to_bill')" :hint="__('parts.search')" autocomplete="off" wire:model.live.debounce.300ms="partSearch" />
    @if ($found->isNotEmpty())
        <ul class="divide-y divide-line rounded-lg border border-line">
            @foreach ($found as $part)
                <li wire:key="found-{{ $part->id }}">
                    <button type="button" wire:click="addPart({{ $part->id }})" class="flex min-h-12 w-full items-center justify-between gap-4 px-3 py-2 text-left hover:bg-brand-pale">
                        <span class="min-w-0 font-medium break-words">{{ $part->fullName() }}</span>
                        <span class="text-right text-sm text-mute tabular-nums">{{ App\Support\Quantity::format($part->qty_on_hand) }} {{ $part->unit->name }}@if ($price)<span class="block font-semibold whitespace-nowrap text-ink">{{ App\Support\Money::format($part->sale_price) }}</span>@endif</span>
                    </button>
                </li>
            @endforeach
        </ul>
    @elseif (trim($search) !== '')
        <x-empty>{{ __('settings.nothing_found') }}</x-empty>
    @endif
    @error('form.items') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
</div>
