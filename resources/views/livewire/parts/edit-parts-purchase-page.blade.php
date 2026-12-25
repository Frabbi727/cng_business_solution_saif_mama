<x-correct-document :document="$purchase" :amount="$purchase->goods_total" :back="route('parts.stock')" :back-label="__('parts.back_to_stock_list')"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed" class="max-w-4xl">
    <x-parts-purchase-fields :$form :$suppliers :$picked :$found :search="$partSearch" :$accounts :$totals />
</x-correct-document>
