<x-correct-document :document="$purchase" :amount="$purchase->goods_total" :back="route('cng.stock')"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed" class="max-w-4xl">
    <x-purchase-fields :$hasCosts :$form :$suppliers :$brands :$models :$colors :$accounts :$totals />
</x-correct-document>
