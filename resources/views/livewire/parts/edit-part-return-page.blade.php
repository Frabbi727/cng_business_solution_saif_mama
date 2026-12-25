<x-correct-document :document="$return" :amount="$return->value" :back="$return->partSale ? route('parts.sales.show', $return->partSale) : route('parts.returns')" :back-label="$return->partSale?->sale_no ?? __('menu.parts_returns')"
    :$preview :$correctionId :deletes="$previewedForm === null" :refreshed="$previewRefreshed">
    <x-part-return-fields :$form :$sale :$picked :$found :search="$partSearch" :$returned :$value :$refund :$accounts />
</x-correct-document>
