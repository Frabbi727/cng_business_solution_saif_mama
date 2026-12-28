<x-correct-document :document="$payment" :amount="$payment->amount" :back="route('people.suppliers.show', $payment->supplier_id)"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-supplier-payment-fields :$form :$suppliers :$supplier :$accounts :$balance />
</x-correct-document>
