<div class="flex flex-col gap-4">
    <x-filter-bar :$preset :error="$dateError">
        <x-field name="type" :label="__('money.what_kind')" :options="$types" wire:model.live="type" />
        <x-field name="accountId" :label="__('money.account')" :options="$accounts" wire:model.live="accountId" />
        <x-field name="status" :label="__('money.deleted_or_not')" :options="$statuses" wire:model.live="status" />
        <x-field name="search" type="search" :label="__('filters.search')" wire:model.live.debounce.300ms="search" />
    </x-filter-bar>
    @if ($status !== 'deleted')
        <dl class="grid gap-3 sm:grid-cols-3">
            @foreach (['in' => [__('money.total_in'), 'bg-act-buy'], 'out' => [__('money.total_out'), 'bg-act-pay'], 'moved' => [__('money.total_moved'), 'bg-act-receive']] as $part => [$label, $colour])
                <div class="flex items-baseline justify-between gap-3 rounded-xl px-4 py-3 text-white sm:block sm:p-4 {{ $colour }}">
                    <dt>{{ $label }}</dt>
                    <dd class="text-lg font-bold whitespace-nowrap tabular-nums lg:text-2xl">{{ App\Support\Money::format($totals[$part]) }}</dd>
                </div>
            @endforeach
        </dl>
    @endif
    <x-card>
        @if ($entries->isEmpty())
            <x-empty>{{ __('filters.no_rows') }}</x-empty>
        @else
            <ul class="divide-y divide-line">
                @foreach ($entries as $entry)
                    <li wire:key="entry-{{ $entry->id }}" @class(['grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 py-3 sm:grid-cols-[7rem_1fr_auto] sm:items-center', 'text-mute line-through' => $entry->isCancelled()])>
                        <time datetime="{{ $entry->date->toDateString() }}" class="text-sm text-mute">{{ $entry->date->format('d/m/Y') }}</time>
                        <div class="order-last col-span-2 min-w-0 sm:order-none sm:col-span-1">
                            <a href="{{ route('money.entries.edit', $entry) }}" class="font-medium text-brand-dark hover:underline">{{ $entry->entryTitle() }}</a>
                            <p class="text-sm break-words text-mute">{{ $entry->entryDetail() }}</p>
                        </div>
                        <p class="text-right font-semibold tabular-nums">{{ App\Support\Money::format($entry->amount) }}</p>
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $entries->links('components.pagination') }}
    </x-card>
</div>
