<div class="flex max-w-3xl flex-col gap-4">
    <x-card :title="$unit->name()">
        <dl class="grid gap-3 sm:grid-cols-3">
            <div><dt class="text-sm text-mute">{{ __('cng.chassis_no') }}</dt><dd class="font-medium break-words">{{ $unit->chassis_no }}</dd></div>
            <div><dt class="text-sm text-mute">{{ __('cng.engine_no') }}</dt><dd class="font-medium break-words">{{ $unit->engine_no }}</dd></div>
            <div><dt class="text-sm text-mute">{{ __('cng.status') }}</dt><dd class="font-medium">{{ $unit->status->label() }}</dd></div>
        </dl>
        @foreach ($unit->contracts as $contract)
            <p wire:key="sale-{{ $contract->id }}" class="mt-3"><a href="{{ route('cng.contracts.show', $contract) }}" class="text-brand-dark hover:underline">{{ $contract->contract_no }}, {{ $contract->customer->name }}</a> <span class="text-sm text-mute">{{ $contract->status->label() }}</span></p>
        @endforeach
        @if ($unit->status === App\Enums\UnitStatus::InStock)<div class="mt-4"><x-button :href="route('cng.sell', ['unit' => $unit->id])">{{ __('menu.cng_sell') }}</x-button></div>@endif
    </x-card>
    @if ($isOwner)
        <x-card :title="__('cng.cost_of_this')">
            <ul class="divide-y divide-line">
                <li class="flex items-center justify-between gap-4 py-3">
                    <span class="min-w-0 break-words">
                        {{ __('cng.price') }}
                        @if ($unit->purchase)
                            <a href="{{ route('cng.purchases.edit', $unit->purchase) }}" class="block text-sm text-brand-dark hover:underline">{{ $unit->purchase->entryTitle() }}, {{ $unit->purchase->supplier->name }}, {{ $unit->purchase->date->format('d/m/Y') }}</a>
                        @endif
                    </span>
                    <span class="whitespace-nowrap tabular-nums">{{ App\Support\Money::format($unit->purchase_price) }}</span>
                </li>
                @unless (App\Support\Money::isZero($unit->extra_share))
                    <li class="flex items-center justify-between gap-4 py-3"><span>{{ __('cng.extra_cost') }}</span><span class="whitespace-nowrap tabular-nums">{{ App\Support\Money::format($unit->extra_share) }}</span></li>
                @endunless
                @foreach ($unit->costs as $cost)
                    <li wire:key="cost-{{ $cost->id }}" @class(['flex items-center justify-between gap-4 py-3', 'text-mute line-through' => $cost->isCancelled()])>
                        <span class="min-w-0 break-words"><a href="{{ route('cng.costs.edit', $cost) }}" class="text-brand-dark hover:underline">{{ $cost->name }}</a> <span class="block text-sm text-mute">{{ $cost->date->format('d/m/Y') }}</span></span>
                        <span class="whitespace-nowrap tabular-nums">{{ App\Support\Money::format($cost->amount) }}</span>
                    </li>
                @endforeach
                <li class="flex items-center justify-between gap-4 py-3 text-lg font-bold"><span>{{ __('cng.total_cost') }}</span><span class="whitespace-nowrap tabular-nums">{{ App\Support\Money::format($unit->total_cost) }}</span></li>
            </ul>
        </x-card>
        <x-item-error />
        @if ($unit->status === App\Enums\UnitStatus::InStock)
            <x-card :title="__('cng.add_cost')">
                <form wire:submit="save" class="flex flex-col gap-4">
                    <x-unit-cost-fields :$form :$accounts />
                    <div><x-button type="submit">{{ __('common.save') }}</x-button></div>
                </form>
            </x-card>
        @endif
        <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
    @endif
    <a href="{{ route('cng.stock') }}" class="inline-flex min-h-control items-center self-start font-medium text-brand-dark hover:underline">{{ __('cng.back_to_stock') }}</a>
</div>
