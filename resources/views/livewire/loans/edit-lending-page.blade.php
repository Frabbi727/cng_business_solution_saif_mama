<x-correct-document :document="$lending" :amount="$lending->amount" :back="route('loans.lent.borrowers.show', $lending->borrower_id)"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-field name="form.borrower_id" :label="__('loans.borrower')" :options="$borrowers" />
    <x-lending-fields :$form :$accounts :$percentIs />
</x-correct-document>
