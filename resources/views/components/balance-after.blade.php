{{-- What the chosen accounts hold now and after this entry, for the owner. Not on a correction, where the old entry is already counted. The parts are described in resources/js/balances.js. --}}
@use('App\Livewire\Concerns\PreviewsCorrections')
@use('App\Models\MoneyAccount')
@props(['parts'])
@can('owner')
    @unless (in_array(PreviewsCorrections::class, class_uses_recursive(Livewire\Livewire::current()), true))
        @php($accounts = MoneyAccount::active()->orderBy('id')->get())
        @php($balances = MoneyAccount::balances($accounts))
        @php($shown = $accounts->mapWithKeys(fn (MoneyAccount $account): array => [$account->id => ['name' => $account->name, 'balance' => $balances[$account->id]]])->all())
        <div wire:ignore wire:key="balance-{{ md5(json_encode([$shown, $parts])) }}" x-data="balanceAfter(@js($shown), @js($parts))" x-cloak x-show="rows.length > 0" aria-live="polite" {{ $attributes->class('flex flex-col gap-1') }}>
            <template x-for="(row, index) in rows" :key="index">
                <p class="flex flex-wrap items-baseline gap-x-2 text-sm tabular-nums" :class="row.below ? 'text-act-pay' : 'text-mute'">
                    <span class="font-medium" x-text="row.name"></span>
                    <span>{{ __('money.now') }} <span x-text="row.now"></span></span>
                    <x-icon name="arrow" class="size-3.5 self-center" />
                    <span>{{ __('money.after') }} <strong class="font-semibold" :class="row.below || 'text-ink'" x-text="row.after"></strong></span>
                    <span x-show="row.below" class="font-medium">{{ __('money.below_zero') }}</span>
                </p>
            </template>
        </div>
    @endunless
@endcan
