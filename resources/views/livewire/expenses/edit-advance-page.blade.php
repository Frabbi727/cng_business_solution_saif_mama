<x-correct-document :document="$advance" :amount="$advance->amount" :back="route('expenses.staff.show', $advance->staff)" :back-label="$advance->staff->name"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-field name="form.staff_id" :label="__('menu.expenses_staff')" :options="$staff" />
    <x-payment-out-fields :$form :$accounts />
</x-correct-document>
