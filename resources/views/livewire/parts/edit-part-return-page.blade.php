<x-correct-document :document="$return" :amount="$return->value" :back="$return->partSale ? route('parts.sales.show', $return->partSale) : route('parts.returns')"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-part-return-fields :$form :$sale :$picked :$found :search="$partSearch" :$returned :$value :$refund :$accounts :$earlierPrices />
</x-correct-document>
