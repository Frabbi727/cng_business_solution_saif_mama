@use('App\Support\Money')
<div class="flex flex-col gap-4">
    @error('item') <p role="alert" class="rounded-lg bg-act-pay/10 px-4 py-3 font-medium text-act-pay">{{ $message }}</p> @enderror
    <x-card>
        <form wire:submit="close" class="flex flex-col gap-4">
            <x-field name="form.date" type="date" :label="__('money.which_day')" max="{{ today()->toDateString() }}" wire:model.live="form.date" class="sm:max-w-xs" />
            @if ($problem)
                <p role="status" class="rounded-lg bg-brand-pale px-4 py-3 font-medium">{{ $problem }}</p>
            @else
                <ul class="grid gap-4 lg:grid-cols-2">
                    @foreach ($accounts as $row)
                        <li wire:key="count-{{ $row['account']->id }}" class="flex flex-col gap-3 rounded-xl border border-line p-4">
                            <h2 class="text-lg font-semibold break-words">{{ $row['account']->name }}</h2>
                            <dl class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 tabular-nums">
                                <dt class="text-mute">{{ __('money.statement_opening') }}</dt><dd class="text-right">{{ Money::format($row['opening']) }}</dd>
                                <dt class="text-mute">{{ __('money.statement_in') }}</dt><dd class="text-right">{{ Money::format($row['in']) }}</dd>
                                <dt class="text-mute">{{ __('money.statement_out') }}</dt><dd class="text-right">{{ Money::format($row['out']) }}</dd>
                                <dt class="border-t border-line pt-1 font-semibold">{{ __('money.should_have') }}</dt><dd class="border-t border-line pt-1 text-right font-semibold">{{ Money::format($row['closing']) }}</dd>
                            </dl>
                            <x-money-field name="form.counts.{{ $row['account']->id }}" :label="$row['mustCount'] ? __('money.counted') : __('money.counted_optional')" />
                        </li>
                    @endforeach
                </ul>
                <x-button type="submit" class="self-start">{{ __('money.close_day') }}</x-button>
            @endif
        </form>
    </x-card>
    <x-card :title="__('money.what_happened_that_day')">
        @if ($movements->isEmpty())
            <x-empty>{{ __('money.nothing_that_day') }}</x-empty>
        @else
            <ul class="divide-y divide-line">
                @foreach ($movements as $line)
                    @php($isIn = Money::compare($line->debit, '0') > 0)
                    <li wire:key="movement-{{ $line->id }}" class="grid grid-cols-[1fr_auto] items-center gap-4 py-2.5">
                        <div class="min-w-0">
                            <p class="font-medium">{{ $line->entry->source->entryTitle() }}</p>
                            <p class="text-sm break-words text-mute">{{ collect([$line->account->name, $line->entry->source->entryDetail()])->filter()->unique()->join(', ') }}</p>
                        </div>
                        <p class="text-right font-semibold tabular-nums {{ $isIn ? 'text-brand-dark' : 'text-act-pay' }}">{{ $isIn ? '+' : '−' }}{{ Money::format($isIn ? $line->debit : $line->credit) }}</p>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
    <h2 class="mt-2 text-xl font-semibold">{{ __('money.earlier_closes') }}</h2>
    <x-filter-bar :$preset :error="$dateError" />
    <x-card>
        @if ($closes->isEmpty())
            <x-empty>{{ __('filters.no_rows') }}</x-empty>
        @else
            <ul class="divide-y divide-line">
                @foreach ($closes as $close)
                    <li wire:key="close-{{ $close->id }}" class="flex flex-col gap-2 py-4">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <h3 @class(['font-semibold', 'text-mute line-through' => $close->reopened_at])>{{ $close->date->format('d/m/Y') }}</h3>
                            @if ($close->reopened_at)
                                <span class="rounded-md bg-act-sell px-2 py-1 text-sm font-semibold text-white">{{ __('money.reopened') }}</span>
                            @elseif ($close->corrected_at)
                                <span class="rounded-md bg-act-receive px-2 py-1 text-sm font-semibold text-white">{{ __('money.corrected_later') }}</span>
                            @endif
                            <span class="text-sm text-mute">{{ $close->closer->name }}, {{ $close->closed_at->format('d/m/Y H:i') }}</span>
                            @if ($close->id === $latestId)
                                <x-button variant="plain" class="ml-auto px-3 text-sm" wire:click="askToReopen({{ $close->id }})">{{ __('money.reopen_day') }}</x-button>
                            @endif
                        </div>
                        <ul class="flex flex-col gap-1">
                            @foreach ($close->counts as $count)
                                <li class="tabular-nums">{{ __('money.count_line', ['name' => $count->moneyAccount->name, 'expected' => Money::format($count->expected), 'counted' => Money::format($count->counted), 'difference' => $count::inWords($count->difference)]) }}</li>
                            @endforeach
                        </ul>
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $closes->links('components.pagination') }}
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
