<x-correct-document :document="$payment" :amount="$payment->amount" :back="route('expenses.edit', $payment->expense)"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-payment-out-fields :$form :$accounts />
</x-correct-document>
