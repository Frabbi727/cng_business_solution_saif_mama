<x-correct-document :document="$sale" :amount="$sale->total" :back="route('parts.sales.show', $sale)" :back-label="$sale->sale_no"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed" :warning="__('parts.use_return')" :$linked>
    <x-part-picker :$found :search="$partSearch" price />
    <x-sale-cart :$form :$picked :$bill :$customer :$customers :$discountTypes />
    <x-sale-payment :$form :$bill :$customerAdvance :$chargeTypes :$customer :$discountTypes :$accounts :due="$baki" class="mt-4" />
</x-correct-document>
