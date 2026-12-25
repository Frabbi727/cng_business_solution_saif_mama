<div class="flex flex-col gap-4">
    <x-item-error />
    <x-card>
        <dl class="mb-2"><x-amount :label="__('expenses.total_unpaid')" :value="$total" class="text-2xl" /></dl>
        @if ($expenses->isEmpty())
            <x-empty>{{ __('filters.no_rows') }}</x-empty>
        @else
            <ul class="divide-y divide-line">
                @foreach ($expenses as $expense)
                    <li wire:key="unpaid-{{ $expense->id }}" class="flex flex-col gap-3 py-3">
                        <div class="flex items-center justify-between gap-4">
                            <div class="min-w-0"><a href="{{ route('expenses.edit', $expense) }}" class="font-medium break-words text-brand-dark underline">{{ $expense->entryTitle() }}</a><p class="text-sm break-words text-mute">{{ $expense->entryDetail() }}</p></div>
                            <div class="flex items-center gap-3"><span class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($dues[$expense->id]) }}</span>
                                @if ($expenseId !== $expense->id)<x-button wire:click="start({{ $expense->id }})">{{ __('expenses.pay') }}</x-button>@endif</div>
                        </div>
                        @if ($expenseId === $expense->id)
                            <form wire:submit="save" class="flex max-w-3xl flex-col gap-4 rounded-xl border border-line p-4">
                                <x-payment-out-fields :$form :$accounts />
                                <div class="flex gap-3"><x-button type="submit">{{ __('expenses.pay') }}</x-button><x-button variant="plain" wire:click="stop">{{ __('common.cancel') }}</x-button></div>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $expenses->links('components.pagination') }}
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
