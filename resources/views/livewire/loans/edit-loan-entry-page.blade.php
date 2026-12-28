<x-correct-document :document="$entry" :amount="$entry->amount" :$back :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-loan-entry-fields :$form :type="$entry->type" :$accounts :$interestIsIn />
</x-correct-document>
