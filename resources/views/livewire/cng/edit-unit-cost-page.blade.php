<x-correct-document :document="$cost" :amount="$cost->amount" :back="route('cng.stock.show', $cost->cng_unit_id)" :back-label="$cost->unit->chassis_no"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-unit-cost-fields :$form :$accounts />
</x-correct-document>
