<div class="flex flex-col gap-4">
    <x-filter-bar :$preset :error="$dateError">
        <x-field name="categoryId" :label="__('expenses.name')" :options="$categories" wire:model.live="categoryId" />
        <x-field name="division" :label="__('expenses.for')" :options="$divisions" wire:model.live="division" />
    </x-filter-bar>
    <x-card>
        <dl class="mb-2"><x-amount :label="__('expenses.total')" :value="$total" class="text-2xl" /></dl>
        @if ($expenses->isEmpty())
            <x-empty>{{ __('filters.no_rows') }}</x-empty>
        @else
            <ul class="divide-y divide-line">
                @foreach ($expenses as $expense)
                    <li wire:key="expense-{{ $expense->id }}" class="flex items-center justify-between gap-4 py-3">
                        <div class="min-w-0">
                            <a href="{{ route('expenses.edit', $expense) }}" class="font-medium break-words text-brand-dark underline">{{ $expense->entryTitle() }}</a>
                            <p class="text-sm break-words text-mute">{{ $expense->division->label() }}, {{ $expense->entryDetail() }}</p>
                        </div>
                        <div class="text-right whitespace-nowrap tabular-nums">
                            <p class="font-semibold">{{ App\Support\Money::format($expense->amount) }}</p>
                            @unless (App\Support\Money::isZero($dues[$expense->id]))<p class="text-sm"><span class="text-mute">{{ __('expenses.unpaid') }}</span> <span class="font-semibold text-act-pay">{{ App\Support\Money::format($dues[$expense->id]) }}</span></p>@endunless
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $expenses->links('components.pagination') }}
    </x-card>
</div>
