<x-correct-document :document="$collection" :amount="$collection->amount" :back="route('loans.lent.borrowers.show', $collection->lending->borrower_id)"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-money-back-fields :$form :$lendings :$accounts />
</x-correct-document>
