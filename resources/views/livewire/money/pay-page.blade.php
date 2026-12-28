<div>
    <x-money-page>
        <x-form-page :title="__('money.new_entry')" :button="__('money.check_entry')">
            <x-supplier-payment-fields :$form :$suppliers :$supplier :$accounts :$balance />
        </x-form-page>
        @unless (App\Support\Money::isZero($unpaidBills))
            <a href="{{ route('expenses.unpaid') }}" class="flex min-h-14 items-center justify-between gap-4 rounded-lg border border-line bg-white px-4 py-2 hover:bg-page">
                <span class="font-medium">{{ __('expenses.total_unpaid') }}</span>
                <span class="flex items-center gap-2 font-semibold whitespace-nowrap text-act-pay tabular-nums">{{ App\Support\Money::format($unpaidBills) }}<x-icon name="chevron" class="size-4 text-mute" /></span>
            </a>
        @endunless
        <x-slot:history>
            <x-money-history :title="$supplier ? __('people.payments_with', ['name' => $supplier->name]) : __('people.supplier_payments')" :rows="$payments" :search-label="__('people.search_supplier_payments')" :$search :$preset :error="$dateError" />
        </x-slot:history>
    </x-money-page>
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
