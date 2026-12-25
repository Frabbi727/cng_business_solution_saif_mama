<x-correct-document :document="$payment" :amount="$payment->amount" :back="route('expenses.edit', $payment->expense)" :back-label="$payment->expense->entryTitle()"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-payment-out-fields :$form :$accounts />
</x-correct-document>
