@use('App\Support\Money')
@use('App\Support\Quantity')
@php($paid = $sale->linesInWords(App\Enums\PaymentPurpose::Payment))
<div class="flex flex-col gap-4">
    <x-item-error />
    <x-record name="sale" :title="$sale->sale_no" :state="$sale->isCancelled() ? __('parts.deleted') : (Money::isZero($sums['due']) ? __('expenses.pay_all') : __('people.baki'))" :tone="$sale->isCancelled() ? 'bad' : (Money::isZero($sums['due']) ? 'good' : 'warn')" :tabs="array_filter([
        'items' => [__('parts.products'), $sale->items->count()],
        'events' => $events->isEmpty() ? null : [__('cng.after_sale'), $events->count()],
        'changes' => Gate::allows('owner') ? __('filters.history') : null,
    ])">
        <x-slot:about>
            @if ($sale->customer)
                <x-about-line icon="person" :href="route('people.customers.show', $sale->customer)">{{ $sale->customer->name }}</x-about-line>
                <x-about-line icon="phone" :href="'tel:'.$sale->customer->phone">{{ $sale->customer->phone }}</x-about-line>
            @else
                <x-about-line icon="person">{{ __('parts.walk_in') }}</x-about-line>
            @endif
            <x-about-line icon="calendar">{{ $sale->date->format('d/m/Y') }}</x-about-line>
        </x-slot:about>
        @unless ($sale->isCancelled())
            <x-slot:actions>
                @unless (Money::isZero($sums['due']))<x-button :href="route('money.receive', ['customer' => $sale->customer_id])"><x-icon name="money" />{{ __('menu.money_receive') }}</x-button>@endunless
                <x-button :variant="Money::isZero($sums['due']) ? 'primary' : 'plain'" :href="route('parts.sell')"><x-icon name="plus" />{{ __('parts.new_sale') }}</x-button>
                <x-button variant="plain" :href="route('print.part-sales', $sale)"><x-icon name="print" />{{ __('common.print') }}</x-button>
                @can('owner')
                    <x-more-menu>
                        @unless (Money::isZero($sums['due']))<x-menu-item icon="minus" wire:click="startMaf">{{ __('enums.adjustment_type.waiver') }}</x-menu-item>@endunless
                        <x-menu-item icon="undo" :href="route('parts.returns.new', ['sale' => $sale->id])">{{ __('menu.parts_returns') }}</x-menu-item>
                        <x-menu-item icon="edit" :href="route('parts.sales.edit', $sale)">{{ __('cng.correct_sale') }}</x-menu-item>
                    </x-more-menu>
                @endcan
            </x-slot:actions>
        @endunless
        <x-slot:notice>
            @if ($sale->isCancelled())
                <div class="mb-2 rounded-lg bg-act-pay/10 px-4 py-3">
                    <p class="font-semibold text-act-pay">{{ __('money.already_deleted') }}</p>
                    @can('owner')<p>{{ __('money.deleted_by', ['name' => $sale->canceller->name, 'time' => $sale->cancelled_at->format('d/m/Y H:i')]) }} {{ __('filters.reason') }}: {{ $sale->cancel_reason }}</p>@endcan
                </div>
            @endif
            <p class="text-sm break-words text-mute">{{ __('money.written_by', ['name' => $sale->creator->name, 'time' => $sale->created_at->format('d/m/Y H:i')]) }}
                @if ($paid)<span class="block text-ink">{{ __('parts.paid_at_sale') }}: {{ $paid }}</span>@endif
                @if ($sale->note)<span class="block text-ink">{{ __('money.note') }}: {{ $sale->note }}</span>@endif</p>
        </x-slot:notice>
        <x-slot:figures>
            <x-figure :label="__('parts.total')" :value="Money::format($sale->total)" />
            <x-figure :label="__('parts.received')" :value="Money::format(Money::sub($sums['paid'], $sale->advance_used))" />
            @foreach ([[__('parts.from_advance'), $sale->advance_used], [__('parts.kept_as_advance'), $sale->advance_kept], [__('enums.adjustment_type.waiver'), $sums['waived']], [__('parts.returned'), $sums['returned']], [__('parts.given_back'), $sums['refunded']]] as [$label, $amount])
                @unless (Money::isZero($amount))<x-figure :$label :value="Money::format($amount)" />@endunless
            @endforeach
            <x-figure :label="__('people.baki')" :value="Money::format($sums['due'])" :tone="Money::isZero($sums['due']) ? '' : 'bad'" />
            @if ($cost !== null && ! $sale->isCancelled())
                <x-figure :label="__('parts.cost')" :value="Money::format($cost)" :title="__('cng.only_owner_sees')" />
                <x-figure :label="__('parts.profit')" :value="Money::format($profit)" :tone="str_starts_with($profit, '-') ? 'bad' : 'good'" :title="__('cng.only_owner_sees')" />
            @endif
        </x-slot:figures>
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
        <x-tab-panel name="items" first>
            <x-panel>
                <x-list-table>
                    <x-slot:head>
                        <th scope="col">{{ __('settings.name') }}</th>
                        <th scope="col" class="text-right max-sm:hidden">{{ __('parts.quantity') }}</th>
                        <th scope="col" class="text-right max-sm:hidden">{{ __('parts.unit_price') }}</th>
                        <th scope="col" class="text-right max-md:hidden">{{ __('cng.discount') }}</th>
                        <th scope="col" class="text-right">{{ __('parts.total') }}</th>
                    </x-slot:head>
                    @foreach ($sale->items as $item)
                        <tr wire:key="item-{{ $item->id }}">
                            <td>
                                <a href="{{ route('parts.stock.show', $item->part) }}" class="font-medium break-words text-brand-dark hover:underline">{{ $item->part->fullName() }}</a>
                                <p class="text-sm text-mute tabular-nums sm:hidden">{{ Quantity::format($item->qty) }} {{ $item->part->unit->name }} × {{ Money::format($item->unit_price) }}</p>
                            </td>
                            <td class="text-right whitespace-nowrap tabular-nums max-sm:hidden">{{ Quantity::format($item->qty) }} <span class="text-mute">{{ $item->part->unit->name }}</span></td>
                            <td class="text-right whitespace-nowrap tabular-nums max-sm:hidden">{{ Money::format($item->unit_price) }}</td>
                            <td class="text-right whitespace-nowrap text-mute tabular-nums max-md:hidden">@unless (Money::isZero($item->discount_amount)){{ Money::format($item->discount_amount) }}@endunless</td>
                            <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ Money::format(Money::add($item->line_total, $item->bill_discount_share)) }}</td>
                        </tr>
                    @endforeach
                    @foreach ([...(Money::isZero($sale->discount_amount) ? [] : [[__('parts.bill_discount'), '−'.Money::format($sale->discount_amount)]]), ...$sale->charges->map(fn ($charge) => [$charge->type->name, Money::format($charge->amount)])] as [$label, $amount])
                        <tr><td class="text-mute">{{ $label }}</td><td class="max-sm:hidden"></td><td class="max-sm:hidden"></td><td class="max-md:hidden"></td><td class="text-right whitespace-nowrap tabular-nums">{{ $amount }}</td></tr>
                    @endforeach
                    <x-slot:foot><th scope="row">{{ __('parts.total') }}</th><td class="max-sm:hidden"></td><td class="max-sm:hidden"></td><td class="max-md:hidden"></td><td class="text-right whitespace-nowrap tabular-nums">{{ Money::format($sale->total) }}</td></x-slot:foot>
                </x-list-table>
            </x-panel>
        </x-tab-panel>
        @if ($events->isNotEmpty())<x-tab-panel name="events"><x-panel><x-contract-events :$events /></x-panel></x-tab-panel>@endif
        @can('owner')<x-tab-panel name="changes"><x-entry-history :entry="$sale" /></x-tab-panel>@endcan
    </x-record>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
