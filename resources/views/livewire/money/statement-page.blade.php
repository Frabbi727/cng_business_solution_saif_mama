<div class="flex flex-col gap-4">
    <x-filter-bar :$preset :error="$dateError" />
    @if ($statement)
        <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach (['opening' => [__('money.statement_opening'), 'bg-act-owner'], 'in' => [__('money.statement_in'), 'bg-act-buy'], 'out' => [__('money.statement_out'), 'bg-act-pay'], 'closing' => [__('money.statement_closing'), 'bg-brand-dark']] as $part => [$label, $colour])
                <div class="flex items-baseline justify-between gap-3 rounded-xl px-4 py-3 text-white sm:block sm:p-4 {{ $colour }}">
                    <dt>{{ $label }}</dt>
                    <dd class="text-lg font-bold whitespace-nowrap tabular-nums sm:text-2xl">{{ App\Support\Money::format($statement[$part]) }}</dd>
                </div>
            @endforeach
        </dl>
        <x-card>
            @if ($rows->isEmpty())
                <x-empty>{{ __('filters.no_rows') }}</x-empty>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($rows as $row)
                        @php($isIn = App\Support\Money::compare($row->debit, '0') > 0)
                        <li wire:key="line-{{ $row->id }}" class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 py-3 sm:grid-cols-[7rem_1fr_9rem_9rem] sm:items-center">
                            <time datetime="{{ $row->date->toDateString() }}" class="text-sm text-mute">{{ $row->date->format('d/m/Y') }}</time>
                            <div class="order-last col-span-2 min-w-0 sm:order-none sm:col-span-1">
                                <p class="font-medium">{{ $row->entry->source->entryTitle() }}</p>
                                @if ($detail = $row->entry->source->entryDetail())
                                    <p class="text-sm break-words text-mute">{{ $detail }}</p>
                                @endif
                            </div>
                            <p class="text-right font-semibold tabular-nums {{ $isIn ? 'text-brand-dark' : 'text-act-pay' }}">{{ $isIn ? '+' : '−' }}{{ App\Support\Money::format($isIn ? $row->debit : $row->credit) }}</p>
                            <p class="col-start-2 text-right text-sm tabular-nums sm:col-start-auto sm:text-base"><span class="text-mute">{{ __('money.balance') }}</span> {{ App\Support\Money::format($row->balance) }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif
            {{ $rows->links('components.pagination') }}
        </x-card>
    @endif
</div>
