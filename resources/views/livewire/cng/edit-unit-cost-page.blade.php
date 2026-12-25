<x-correct-document :document="$cost" :amount="$cost->amount" :back="route('cng.stock.show', $cost->cng_unit_id)"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-unit-cost-fields :$form :$accounts />
</x-correct-document>
