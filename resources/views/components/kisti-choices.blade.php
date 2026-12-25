{{-- Fills in the first 1, 2 or 3 open kisti with one tap. Pair with the App\Livewire\Concerns\CollectsMoney trait. --}}
@props(['contractId', 'schedule', 'typed' => ''])
@php($open = collect($schedule)->where('state', '!==', App\Enums\KistiState::Paid)->count())
@if ($open > 0)
    <div role="group" aria-label="{{ __('cng.next_choices') }}" {{ $attributes->class('flex flex-wrap gap-2') }}>
        @foreach (range(1, min(3, $open)) as $count)
            @php($amount = App\Support\KistiSchedule::leftOfFirst($schedule, $count))
            @php($isChosen = App\Support\Money::parse((string) $typed) === $amount)
            <button type="button" wire:key="choice-{{ $contractId }}-{{ $count }}" wire:click="fillKisti({{ $contractId }}, {{ $count }})" aria-pressed="{{ $isChosen ? 'true' : 'false' }}"
                @class(['min-h-control rounded-md border px-3 text-left text-sm', 'border-brand bg-brand-pale text-brand-dark' => $isChosen, 'border-line bg-white hover:bg-page' => ! $isChosen])>
                <span class="block font-medium">{{ trans_choice('cng.kisti_count', $count) }}</span><span class="block tabular-nums">{{ App\Support\Money::format($amount) }}</span>
            </button>
        @endforeach
    </div>
@endif
