<x-correct-document :document="$collection" :amount="$collection->amount" :back="route('loans.lent.borrowers.show', $collection->lending->borrower_id)"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    @if ($collection->is_waived)
        <x-lending-waive-fields />
    @else
        <x-money-back-fields :$form :$lendings :$accounts />
    @endif
</x-correct-document>
