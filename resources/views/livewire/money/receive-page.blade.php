@use('App\Support\Money')
<div>
    <x-money-page>
        <x-item-error />
        @if ($savedId !== null)
            <div role="status" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-brand bg-brand-pale px-4 py-3">
                <p class="flex items-center gap-2 font-semibold text-brand-dark"><x-icon name="check" />{{ __('settings.saved') }}</p>
                <x-button :href="route('print.receipts', $savedId)"><x-icon name="print" class="size-4.5" />{{ __('people.print_receipt') }}</x-button>
            </div>
        @endif
        @if ($customer === null)
            <x-card :title="__('people.who_paid')">
                <x-customer-picker :form="[]" :customer="null" :$customers :dues="$customerDues" :can-add-customer="false" :searched="trim($customerSearch) !== ''" bare />
            </x-card>
        @else
            <section class="rounded-lg border border-line bg-white">
                <div class="flex items-start justify-between gap-4 p-4 sm:px-6">
                    <div class="min-w-0">
                        <h2 class="text-xl font-semibold break-words"><a href="{{ route('people.customers.show', $customer) }}" class="hover:text-brand-dark hover:underline">{{ $customer->name }}</a></h2>
                        <p class="text-mute">{{ $customer->phone }}</p>
                        @if ($bills->isNotEmpty())<p class="mt-1">{{ __('people.total_baki') }} <span class="text-xl font-semibold whitespace-nowrap text-act-pay tabular-nums">{{ Money::format($totalDue) }}</span></p>@endif
                    </div>
                    <x-button variant="plain" wire:click="changeCustomer">{{ __('cng.change') }}</x-button>
                </div>
                @if ($bills->isEmpty())
                    <x-empty icon="check" class="border-t border-line">{{ __('people.nothing_owed') }}</x-empty>
                @else
                    <form wire:submit="save">
                        <ul class="divide-y divide-line border-y border-line">
                            @foreach ($bills as $bill)
                                @if ($bill instanceof App\Models\PartSale)
                                    <li wire:key="sale-{{ $bill->id }}" class="grid items-start gap-3 p-4 sm:grid-cols-2 sm:px-6">
                                        <div class="min-w-0">
                                            <a href="{{ route('parts.sales.show', $bill) }}" class="font-semibold text-brand-dark hover:underline">{{ $bill->sale_no }}</a>
                                            <p class="text-sm text-mute">{{ __('enums.item_type.part_sale') }}, {{ $bill->date->format('d/m/Y') }}</p>
                                            <p>{{ __('people.baki') }} <span class="font-semibold whitespace-nowrap tabular-nums">{{ Money::format($saleSums[$bill->id]['due']) }}</span></p>
                                        </div>
                                        <x-money-field :name="'form.sales.'.$bill->id" :label="__('people.received_now')" lead wire:model.live.debounce.500ms="form.sales.{{ $bill->id }}" />
                                    </li>
                                    @continue
                                @endif
                                @php($contract = $bill)
                                @php($position = $positions[$contract->id])
                                <li wire:key="contract-{{ $contract->id }}" class="grid items-start gap-3 p-4 sm:grid-cols-2 sm:px-6">
                                    <div class="min-w-0">
                                        <a href="{{ route('cng.contracts.show', $contract) }}" class="font-semibold text-brand-dark hover:underline">{{ $contract->contract_no }}</a>
                                        <p class="text-sm break-words text-mute">{{ $contract->unit->name() }}, {{ $contract->unit->chassis_no }}</p>
                                        <p>{{ __('people.baki') }} <span class="font-semibold whitespace-nowrap tabular-nums">{{ Money::format($position['due']) }}</span></p>
                                        @unless (Money::isZero($position['overdue']))<p class="font-medium text-act-pay">{{ __('cng.overdue') }} <span class="whitespace-nowrap tabular-nums">{{ Money::format($position['overdue']) }}</span></p>@endunless
                                        @unless (Money::isZero($position['today']))<p class="font-medium">{{ __('cng.due_today') }} <span class="whitespace-nowrap tabular-nums">{{ Money::format($position['today']) }}</span></p>@endunless
                                        @if ($position['next'])<p class="text-sm text-mute">{{ __('cng.next_kisti') }} {{ Carbon\CarbonImmutable::parse($position['next']['date'])->format('d/m/Y') }}, <span class="whitespace-nowrap tabular-nums">{{ Money::format($position['next']['amount']) }}</span></p>@endif
                                    </div>
                                    <x-money-field :name="'form.amounts.'.$contract->id" :label="__('people.received_now')" lead wire:model.live.debounce.500ms="form.amounts.{{ $contract->id }}" />
                                    <x-kisti-choices :contract-id="$contract->id" :schedule="$position['schedule']" :typed="$form['amounts'][$contract->id] ?? ''" class="sm:col-span-2" />
                                </li>
                            @endforeach
                        </ul>
                        <div class="flex flex-col gap-4 p-4 sm:px-6">
                            @error('form.amounts') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
                            <x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.to_which_account')" notes way="in" :amounts="['form.amounts', 'form.sales']" />
                            <div class="grid gap-4 sm:grid-cols-2">
                                @can('owner')<x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />@else @error('form.date') <p role="alert" class="font-medium text-act-pay">{{ $message }}</p> @enderror @endcan
                                <x-field name="form.note" :label="__('money.note')" maxlength="300" />
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-b-lg border-t border-line bg-brand-pale px-4 py-3 sm:px-6">
                            <dl class="text-brand-dark"><x-amount :label="__('people.total_received')" :value="$total" class="text-2xl" /></dl>
                            <x-button type="submit" class="max-sm:w-full"><x-icon name="check" class="size-4.5" />{{ __('people.check_collection') }}</x-button>
                        </div>
                    </form>
                @endif
            </section>
        @endif
        @if ($payments)
            <x-slot:history>
                <x-money-history :title="$customer ? __('people.payments_of', ['name' => $customer->name]) : __('people.customer_payments')" :rows="$payments" :search-label="__('people.search_customer_payments')" :$search :$preset :error="$dateError" />
            </x-slot:history>
        @endif
    </x-money-page>
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
