<x-correct-document :document="$entry" :amount="$entry->amount" :back="route('money.entries')"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-money-entry-fields :transfer="$isTransfer" :$accounts />
</x-correct-document>
