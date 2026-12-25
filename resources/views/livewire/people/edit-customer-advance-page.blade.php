<x-correct-document :document="$advance" :amount="$advance->amount" :back="route('people.customers.show', $advance->customer)" :back-label="$advance->customer->name"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-customer-advance-fields :$form :$accounts :type="$advance->type" />
</x-correct-document>
