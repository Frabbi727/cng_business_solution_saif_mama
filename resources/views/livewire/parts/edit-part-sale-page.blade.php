<x-correct-document :document="$sale" :amount="$sale->total" :back="route('parts.sales.show', $sale)" :back-label="$sale->sale_no"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed" :warning="__('parts.use_return')" :$linked>
    <x-part-sale-fields :$form :$picked :$found :search="$partSearch" :$customer :$customers :$discountTypes :$bill :$baki :$accounts :can-add-customer="false" />
</x-correct-document>
