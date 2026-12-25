@use('App\Support\Money')
<div class="flex flex-col gap-4">
    <x-item-error />
    <x-record name="customer" :title="$customer->name" :off="! $customer->is_active" :tabs="[
        'history' => __('people.dues_and_payments'),
        'bills' => [__('menu.parts_sales'), $partSales->total()],
        'contracts' => [__('menu.cng_contracts'), $contracts->count()],
    ]">
        <x-slot:about>
            <x-about-line icon="phone" :href="'tel:'.$customer->phone">{{ $customer->phone }}</x-about-line>
            <x-about-line icon="card">{{ __('people.nid') }} {{ $customer->nid }}</x-about-line>
            @if ($customer->address)<x-about-line icon="pin">{{ $customer->address }}</x-about-line>@endif
            @if ($customer->guarantor_name || $customer->guarantor_phone)<x-about-line icon="shield">{{ __('people.guarantor') }}: {{ collect([$customer->guarantor_name, $customer->guarantor_phone])->filter()->join(', ') }}</x-about-line>@endif
        </x-slot:about>
        <x-slot:actions>
            @unless (Money::isZero($baki))<x-button :href="route('money.receive', ['customer' => $customer->id])"><x-icon name="money" />{{ __('menu.money_receive') }}</x-button>@endunless
            <x-person-buttons :person="$customer" :edit="route('people.customers.edit', $customer)" />
        </x-slot:actions>
        <x-slot:figures>
            <x-figure :label="__('people.total_bill')" :value="Money::format($totals['bill'])" />
            <x-figure :label="__('people.total_paid')" :value="Money::format($totals['paid'])" />
            <x-figure :label="__('people.total_baki')" :value="Money::format($baki)" :tone="Money::isZero($baki) ? '' : 'bad'" />
        </x-slot:figures>
        <x-tab-panel name="history" first><x-party-history :$history :added="__('people.baki_added')" :taken="__('people.baki_paid')" :balance-label="__('people.baki')" /></x-tab-panel>
        <x-tab-panel name="bills"><x-panel :rows="$partSales"><x-part-sale-list :sales="$partSales" :sums="$saleSums" :with-customer="false" /></x-panel></x-tab-panel>
        <x-tab-panel name="contracts"><x-panel><x-contract-list :$contracts :$sums :with-customer="false" /></x-panel></x-tab-panel>
    </x-record>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
