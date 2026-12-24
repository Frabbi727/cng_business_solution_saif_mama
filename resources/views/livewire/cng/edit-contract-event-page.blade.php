<x-correct-document :document="$event" :amount="$event->shownAmount()" :back="route('cng.contracts.show', $event->contract)" :back-label="$event->contract->contract_no"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-contract-change-fields :$change :$form :$accounts />
    <x-field name="form.note" :label="__('money.note')" maxlength="300" />
</x-correct-document>
