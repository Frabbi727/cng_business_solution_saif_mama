<x-correct-document :document="$contract" :amount="$contract->netPrice()" :back="route('cng.contracts.show', $contract)"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed" :warning="__('cng.use_return')" :$linked>
    <x-sale-fields :$form :$unit :$units :$customer :$customers :$discountTypes :$isKisti :$accounts :can-add-customer="false" />
    @if ($terms['principal'] !== null && ! str_starts_with($terms['principal'], '-'))
        <dl class="grid grid-cols-2 gap-4 rounded-xl bg-brand-pale p-4 text-brand-dark sm:grid-cols-4">
            @unless (App\Support\Money::isZero($terms['discount_amount']))<x-amount :label="__('cng.discount')" :value="$terms['discount_amount']" />@endunless
            <x-amount :label="__('cng.principal')" :value="$terms['principal']" />
            @if ($isKisti && $total !== null)
                <x-amount :label="__('cng.interest')" :value="$terms['interest_total']" />
                <x-amount :label="__('cng.total_payable')" :value="$total" class="text-xl" />
                @if ($kisti !== null)<x-amount :label="__('cng.monthly_kisti')" :value="$kisti" class="text-xl" />@endif
            @endif
        </dl>
    @endif
</x-correct-document>
