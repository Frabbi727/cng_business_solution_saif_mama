<x-correct-document :document="$purchase" :amount="$purchase->goods_total" :back="route('cng.stock')" :back-label="__('cng.back_to_stock')"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed" class="max-w-4xl">
    <x-purchase-fields :$form :$suppliers :$brands :$models :$colors :$accounts :$totals />
</x-correct-document>
