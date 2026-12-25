{{-- Pair with the App\Livewire\Concerns\WithFilters trait. Put the page's own filters in the slot. --}}
@props(['preset', 'error' => null])
<div class="flex flex-col gap-3 rounded-lg border border-line bg-white p-3 sm:px-4">
    <div class="tab-list gap-1" role="group" aria-label="{{ __('filters.period') }}">
        @foreach (App\Enums\DatePreset::cases() as $choice)
            <button type="button" wire:key="preset-{{ $choice->value }}" wire:click="$set('preset', '{{ $choice->value }}')" aria-pressed="{{ $preset === $choice->value ? 'true' : 'false' }}"
                class="min-h-control shrink-0 rounded-md px-3 font-medium text-mute hover:bg-page hover:text-ink aria-pressed:bg-brand-pale aria-pressed:text-brand-dark">{{ $choice->label() }}</button>
        @endforeach
    </div>
    <div class="grid grid-cols-2 gap-3 sm:flex sm:flex-wrap sm:items-end sm:[&>div]:min-w-44">
        <x-field name="from" type="date" :label="__('filters.from')" wire:model.live="from" />
        <x-field name="to" type="date" :label="__('filters.to')" wire:model.live="to" />
        {{ $slot }}
    </div>
    @if ($error)<p role="alert" class="font-medium text-act-pay">{{ $error }}</p>@endif
</div>
