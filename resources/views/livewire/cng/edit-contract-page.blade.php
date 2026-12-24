<x-correct-document :document="$contract" :amount="$contract->netPrice()" :back="route('cng.contracts.show', $contract)" :back-label="$contract->contract_no"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed" :warning="__('cng.use_return')" :$linked>
    <x-sale-fields :$form :$unit :$units :$customer :$customers :$discountTypes :$terms :$total :$kisti :$isKisti :$accounts :can-add-customer="false" />
</x-correct-document>
