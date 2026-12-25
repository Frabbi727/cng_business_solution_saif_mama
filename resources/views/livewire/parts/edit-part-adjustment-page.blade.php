<x-correct-document :document="$adjustment" :amount="$adjustment->shownAmount()" :back="route('parts.count')" :back-label="__('menu.parts_count')"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-adjustment-fields :$form :$part :$found :search="$partSearch" :$kinds />
</x-correct-document>
