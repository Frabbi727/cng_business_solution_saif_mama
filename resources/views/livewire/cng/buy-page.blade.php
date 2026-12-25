<div>
    <x-form-page class="max-w-4xl!">
        <x-purchase-fields :$form :$suppliers :$brands :$models :$colors :$accounts :$totals />
    </x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
