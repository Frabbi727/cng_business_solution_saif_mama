<x-correct-document :document="$advance" :amount="$advance->amount" :back="route('people.customers.show', $advance->customer)"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-customer-advance-fields :$form :$accounts :type="$advance->type" />
</x-correct-document>
