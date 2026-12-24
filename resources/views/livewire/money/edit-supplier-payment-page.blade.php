<x-correct-document :document="$payment" :amount="$payment->amount" :back="route('people.suppliers.show', $payment->supplier_id)" :back-label="$payment->supplier->name"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-supplier-payment-fields :$form :$types :$suppliers :$accounts :$balance />
</x-correct-document>
