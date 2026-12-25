<div class="flex max-w-4xl flex-col gap-4">
    <x-item-error />
    <x-card class="flex flex-col gap-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <h2 class="text-2xl font-semibold">{{ $sale->sale_no }}</h2>
                @if ($sale->customer)
                    <p class="break-words"><a href="{{ route('people.customers.show', $sale->customer) }}" class="font-medium text-brand-dark hover:underline">{{ $sale->customer->name }}</a>, <a href="tel:{{ $sale->customer->phone }}" class="text-brand-dark hover:underline">{{ $sale->customer->phone }}</a></p>
                @else
                    <p>{{ __('parts.walk_in') }}</p>
                @endif
                <p class="text-sm text-mute">{{ $sale->date->format('d/m/Y') }}, {{ __('money.written_by', ['name' => $sale->creator->name, 'time' => $sale->created_at->format('d/m/Y H:i')]) }}</p>
            </div>
            <p class="rounded-xl bg-brand-dark px-5 py-3 text-white">{{ __('people.baki') }}<span class="block text-3xl font-bold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($sums['due']) }}</span></p>
        </div>
        @if ($sale->isCancelled())
            <div class="rounded-lg bg-act-pay/10 px-4 py-3">
                <p class="font-semibold text-act-pay">{{ __('money.already_deleted') }}</p>
                @can('owner')<p>{{ __('money.deleted_by', ['name' => $sale->canceller->name, 'time' => $sale->cancelled_at->format('d/m/Y H:i')]) }} {{ __('filters.reason') }}: {{ $sale->cancel_reason }}</p>@endcan
            </div>
        @endif
        <ul class="divide-y divide-line border-y border-line">
            @foreach ($sale->items as $item)
                <li wire:key="item-{{ $item->id }}" class="flex items-start justify-between gap-4 py-3">
                    <div class="min-w-0">
                        <a href="{{ route('parts.stock.show', $item->part) }}" class="font-medium break-words text-brand-dark hover:underline">{{ $item->part->fullName() }}</a>
                        <p class="text-sm text-mute tabular-nums">{{ App\Support\Quantity::format($item->qty) }} {{ $item->part->unit->name }} × {{ App\Support\Money::format($item->unit_price) }}
                            @unless (App\Support\Money::isZero($item->discount_amount)), {{ __('cng.discount') }} {{ App\Support\Money::format($item->discount_amount) }}@endunless</p>
                    </div>
                    <p class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format(App\Support\Money::add($item->line_total, $item->bill_discount_share)) }}</p>
                </li>
            @endforeach
        </ul>
        <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
            @unless (App\Support\Money::isZero($sale->discount_amount))<x-amount :label="__('parts.bill_discount')" :value="$sale->discount_amount" />@endunless
            @foreach ($sale->charges as $charge)<x-amount :label="$charge->type->name" :value="$charge->amount" />@endforeach
            <x-amount :label="__('parts.total')" :value="$sale->total" />
            @unless (App\Support\Money::isZero($sale->advance_used))<x-amount :label="__('parts.from_advance')" :value="$sale->advance_used" />@endunless
            <x-amount :label="__('parts.received')" :value="App\Support\Money::sub($sums['paid'], $sale->advance_used)" />
            @unless (App\Support\Money::isZero($sale->advance_kept))<x-amount :label="__('parts.kept_as_advance')" :value="$sale->advance_kept" />@endunless
            @unless (App\Support\Money::isZero($sums['waived']))<x-amount :label="__('enums.adjustment_type.waiver')" :value="$sums['waived']" />@endunless
            @unless (App\Support\Money::isZero($sums['returned']))<x-amount :label="__('parts.returned')" :value="$sums['returned']" />@endunless
            @unless (App\Support\Money::isZero($sums['refunded']))<x-amount :label="__('parts.given_back')" :value="$sums['refunded']" />@endunless
        </dl>
        @if ($receivedIn = $sale->linesInWords(App\Enums\PaymentPurpose::Payment))<p class="break-words text-mute">{{ __('parts.paid_at_sale') }}: {{ $receivedIn }}</p>@endif
        @if ($sale->note)<p class="break-words text-mute">{{ __('money.note') }}: {{ $sale->note }}</p>@endif
    </x-card>
    @if ($cost !== null && ! $sale->isCancelled())
        <x-card :title="__('cng.only_owner_sees')">
            <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <x-amount :label="__('parts.cost')" :value="$cost" />
                <x-amount :label="__('parts.profit')" :value="$profit" @class(['text-act-pay' => str_starts_with($profit, '-')]) />
            </dl>
        </x-card>
    @endif
    @unless ($sale->isCancelled())
        <div class="flex flex-wrap gap-3">
            <x-button :href="route('parts.sell')"><x-icon name="plus" />{{ __('parts.new_sale') }}</x-button>
            <x-button variant="plain" :href="route('print.part-sales', $sale)"><x-icon name="print" />{{ __('common.print') }}</x-button>
            @unless (App\Support\Money::isZero($sums['due']))
                <x-button :href="route('money.receive', ['customer' => $sale->customer_id])">{{ __('menu.money_receive') }}</x-button>
                @can('owner')<x-button variant="plain" wire:click="startMaf">{{ __('enums.adjustment_type.waiver') }}</x-button>@endcan
            @endunless
            @can('owner')
                <x-button variant="plain" :href="route('parts.returns', ['sale' => $sale->id])">{{ __('menu.parts_returns') }}</x-button>
                <x-button variant="plain" :href="route('parts.sales.edit', $sale)">{{ __('cng.correct_sale') }}</x-button>
            @endcan
        </div>
    @endunless
    @can('owner')
        @if ($isForgiving)
            <x-card :title="__('enums.adjustment_type.waiver')">
                <form wire:submit="save" class="flex flex-col gap-4">
                    <x-contract-change-fields change="waive" :$form :accounts="[]" />
                    <x-field name="form.reason" :label="__('money.reason')" maxlength="300" />
                    <div class="flex flex-wrap gap-3"><x-button type="submit">{{ __('common.save') }}</x-button><x-button variant="plain" wire:click="stop">{{ __('common.cancel') }}</x-button></div>
                </form>
            </x-card>
        @endif
    @endcan
    @if ($events->isNotEmpty())
        <x-card :title="__('cng.after_sale')"><x-contract-events :$events /></x-card>
    @endif
    <x-entry-history :entry="$sale" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
