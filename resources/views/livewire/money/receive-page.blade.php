<div class="flex max-w-3xl flex-col gap-4">
    <x-item-error />
    @if ($savedId !== null)
        <x-card><p class="mb-3 font-semibold">{{ __('settings.saved') }}</p><x-button :href="route('print.receipts', $savedId)">{{ __('people.print_receipt') }}</x-button></x-card>
    @endif
    @if ($customer === null)
        <x-card :title="__('people.customer')">
            <x-field name="customerSearch" type="search" :label="__('people.search_customer')" wire:model.live.debounce.300ms="customerSearch" />
            <ul class="mt-2 divide-y divide-line">
                @foreach ($customers as $choice)
                    <li wire:key="customer-{{ $choice->id }}"><button type="button" wire:click="chooseCustomer({{ $choice->id }})" class="min-h-control w-full py-2 text-left hover:bg-brand-pale"><span class="font-medium break-words">{{ $choice->name }}</span><span class="block text-sm text-mute">{{ $choice->phone }}</span></button></li>
                @endforeach
            </ul>
            @if ($customers->isEmpty() && trim($customerSearch) !== '')<x-empty class="mt-2">{{ __('filters.no_rows') }}</x-empty>@endif
        </x-card>
    @else
        <x-card>
            <div class="flex items-center justify-between gap-4">
                <p class="min-w-0 break-words"><span class="text-xl font-semibold">{{ $customer->name }}</span><span class="block text-mute">{{ $customer->phone }}</span></p>
                <x-button variant="plain" wire:click="changeCustomer">{{ __('cng.change') }}</x-button>
            </div>
            @if ($bills->isEmpty())
                <x-empty class="mt-4">{{ __('people.nothing_owed') }}</x-empty>
            @else
                <form wire:submit="save" class="mt-4 flex flex-col gap-4">
                    @foreach ($bills as $bill)
                        @if ($bill instanceof App\Models\PartSale)
                            <div wire:key="sale-{{ $bill->id }}" class="grid gap-3 rounded-xl border border-line p-4 sm:grid-cols-2">
                                <div class="min-w-0">
                                    <a href="{{ route('parts.sales.show', $bill) }}" class="font-semibold text-brand-dark hover:underline">{{ $bill->sale_no }}</a>
                                    <p class="text-sm text-mute">{{ __('enums.item_type.part_sale') }}, {{ $bill->date->format('d/m/Y') }}</p>
                                    <p>{{ __('people.baki') }} <span class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($saleSums[$bill->id]['due']) }}</span></p>
                                </div>
                                <x-money-field :name="'form.sales.'.$bill->id" :label="__('people.received_now')" wire:model.live.debounce.500ms="form.sales.{{ $bill->id }}" />
                            </div>
                            @continue
                        @endif
                        @php($contract = $bill)
                        @php($position = $positions[$contract->id])
                        <div wire:key="contract-{{ $contract->id }}" class="grid gap-3 rounded-xl border border-line p-4 sm:grid-cols-2">
                            <div class="min-w-0">
                                <a href="{{ route('cng.contracts.show', $contract) }}" class="font-semibold text-brand-dark hover:underline">{{ $contract->contract_no }}</a>
                                <p class="text-sm break-words text-mute">{{ $contract->unit->name() }}, {{ $contract->unit->chassis_no }}</p>
                                <p>{{ __('people.baki') }} <span class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($position['due']) }}</span></p>
                                @unless (App\Support\Money::isZero($position['overdue']))<p class="font-medium text-act-pay">{{ __('cng.overdue') }} <span class="whitespace-nowrap tabular-nums">{{ App\Support\Money::format($position['overdue']) }}</span></p>@endunless
                                @unless (App\Support\Money::isZero($position['today']))<p class="font-medium">{{ __('cng.due_today') }} <span class="whitespace-nowrap tabular-nums">{{ App\Support\Money::format($position['today']) }}</span></p>@endunless
                                @if ($position['next'])<p class="text-sm text-mute">{{ __('cng.next_kisti') }} {{ Carbon\CarbonImmutable::parse($position['next']['date'])->format('d/m/Y') }}, <span class="whitespace-nowrap tabular-nums">{{ App\Support\Money::format($position['next']['amount']) }}</span></p>@endif
                            </div>
                            <x-money-field :name="'form.amounts.'.$contract->id" :label="__('people.received_now')" wire:model.live.debounce.500ms="form.amounts.{{ $contract->id }}" />
                            <x-kisti-choices :contract-id="$contract->id" :schedule="$position['schedule']" :typed="$form['amounts'][$contract->id] ?? ''" class="sm:col-span-2" />
                        </div>
                    @endforeach
                    @error('form.amounts') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
                    <x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.to_which_account')" notes />
                    <div class="grid gap-4 sm:grid-cols-2">
                        @can('owner')<x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />@else @error('form.date') <p role="alert" class="font-medium text-act-pay">{{ $message }}</p> @enderror @endcan
                        <x-field name="form.note" :label="__('money.note')" maxlength="300" />
                    </div>
                    <dl class="rounded-xl bg-brand-pale p-4 text-brand-dark"><x-amount :label="__('people.total_received')" :value="$total" class="text-2xl" /></dl>
                    <div class="flex justify-end border-t border-line pt-4"><x-button type="submit" class="max-sm:w-full"><x-icon name="check" class="size-4.5" />{{ __('people.check_collection') }}</x-button></div>
                </form>
            @endif
        </x-card>
    @endif
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
