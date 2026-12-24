{{-- Pair with the App\Livewire\Concerns\WithFilters trait. Put the page's own filters in the slot. --}}
@props(['preset', 'error' => null])
<x-card>
    <div class="flex gap-2 overflow-x-auto pb-3" role="group" aria-label="{{ __('filters.period') }}">
        @foreach (App\Enums\DatePreset::cases() as $choice)
            <button type="button" wire:key="preset-{{ $choice->value }}" wire:click="$set('preset', '{{ $choice->value }}')" aria-pressed="{{ $preset === $choice->value ? 'true' : 'false' }}"
                class="min-h-11 shrink-0 rounded-full border border-line bg-white px-4 font-medium aria-pressed:border-brand aria-pressed:bg-brand aria-pressed:text-white">{{ $choice->label() }}</button>
        @endforeach
    </div>
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-6">
        <x-field name="from" type="date" :label="__('filters.from')" wire:model.live="from" />
        <x-field name="to" type="date" :label="__('filters.to')" wire:model.live="to" />
        {{ $slot }}
    </div>
    @if ($error)
        <p role="alert" class="mt-3 font-medium text-act-pay">{{ $error }}</p>
    @endif
</x-card>
