<x-correct-document :document="$return" :amount="$return->value" :back="route('parts.supplier-returns')"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-supplier-return-fields :$form :$suppliers :$balance :$picked :$found :search="$partSearch" :$value :$accounts />
</x-correct-document>
