{{-- Pair with the App\Livewire\Concerns\PreviewsCorrections trait. --}}
@props(['preview', 'token', 'deletes' => false, 'refreshed' => false, 'linked' => [], 'warning' => null])
@if ($preview)
    <dialog wire:key="preview-{{ $token }}" wire:ignore.self x-data x-init="$el.showModal()"
        x-on:cancel.prevent="$wire.closePreview()" aria-labelledby="preview-title"
        class="m-auto max-h-[calc(100dvh-2rem)] w-[min(36rem,calc(100vw-2rem))] overflow-y-auto rounded-xl p-6 backdrop:bg-black/50">
        <h2 id="preview-title" class="text-lg font-semibold">{{ $deletes ? __('money.preview_delete') : __('money.preview_change') }}</h2>
        @if ($refreshed)
            <p role="alert" class="mt-3 rounded-lg bg-act-sell/10 px-4 py-3 font-medium">{{ __('money.preview_refreshed') }}</p>
        @endif
        @if ($preview['belowZero'])
            <p role="alert" class="mt-3 rounded-lg bg-act-pay/10 px-4 py-3 font-medium text-act-pay">{{ __('money.preview_below_zero', ['accounts' => implode(', ', $preview['belowZero'])]) }}</p>
        @endif
        @if ($linked)
            <div class="mt-3 rounded-lg bg-act-pay/10 px-4 py-3"><p class="font-medium">{{ __('money.deleted_together') }}</p><ul class="list-disc pl-5">@foreach ($linked as $line)<li>{{ $line }}</li>@endforeach</ul></div>
        @endif
        @if ($warning)<p class="mt-3 text-mute">{{ $warning }}</p>@endif
        @if ($preview['details'] || $preview['balances'] || $preview['profits'] || $preview['closes'])
            <table class="mt-4 w-full text-left">
                <thead class="text-sm text-mute">
                    <tr><th class="pb-1 font-medium">{{ __('money.what_changes') }}</th><th class="pb-1 text-right font-medium">{{ __('money.now') }}</th><th class="pb-1 text-right font-medium">{{ __('money.after') }}</th></tr>
                </thead>
                <tbody>
                    @foreach ($preview['details'] as $row)
                        <tr class="border-t border-line align-top"><th scope="row" class="py-2 pr-3 font-medium">{{ $row['label'] }}</th><td class="py-2 pl-2 text-right break-words">{{ $row['old'] }}</td><td class="py-2 pl-2 text-right font-semibold break-words">{{ $row['new'] }}</td></tr>
                    @endforeach
                    @foreach ($preview['balances'] as $row)
                        <tr class="border-t border-line align-top"><th scope="row" class="py-2 pr-3 font-medium break-words">{{ $row['name'] }}</th><td class="py-2 pl-2 text-right tabular-nums">{{ App\Support\Money::format($row['before']) }}</td><td class="py-2 pl-2 text-right font-semibold tabular-nums">{{ App\Support\Money::format($row['after']) }}</td></tr>
                    @endforeach
                    @foreach ($preview['profits'] as $row)
                        <tr class="border-t border-line align-top"><th scope="row" class="py-2 pr-3 font-medium">{{ __('money.profit_of', ['month' => Carbon\CarbonImmutable::parse($row['month'].'-01')->format('m/Y')]) }}</th><td class="py-2 pl-2 text-right tabular-nums">{{ App\Support\Money::format($row['before']) }}</td><td class="py-2 pl-2 text-right font-semibold tabular-nums">{{ App\Support\Money::format($row['after']) }}</td></tr>
                    @endforeach
                    @foreach ($preview['closes'] as $row)
                        <tr class="border-t border-line align-top"><th scope="row" class="py-2 pr-3 font-medium break-words">{{ __('money.close_of', ['date' => Carbon\CarbonImmutable::parse($row['date'])->format('d/m/Y'), 'name' => $row['name']]) }}</th><td class="py-2 pl-2 text-right tabular-nums">{{ App\Models\DayCloseCount::inWords($row['before']) }}</td><td class="py-2 pl-2 text-right font-semibold tabular-nums">{{ App\Models\DayCloseCount::inWords($row['after']) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        @unless ($preview['balances'] || $preview['profits'] || $preview['closes'])
            <p class="mt-3">{{ __('money.no_money_changes') }}</p>
        @endunless
        <div class="mt-6 flex flex-wrap justify-end gap-3">
            <x-button variant="plain" wire:click="closePreview" autofocus>{{ __('common.cancel') }}</x-button>
            <x-button :variant="$deletes ? 'danger' : 'primary'" wire:click="confirmPreview('{{ $token }}')">{{ $deletes ? __('money.delete_now') : __('money.change_now') }}</x-button>
        </div>
    </dialog>
@endif
