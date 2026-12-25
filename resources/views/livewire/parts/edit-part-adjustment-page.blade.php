<x-correct-document :document="$adjustment" :amount="$adjustment->shownAmount()" :back="route('parts.count')"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-adjustment-fields :$form :$part :$found :search="$partSearch" :$kinds />
</x-correct-document>
