<div>
    <x-form-page class="max-w-4xl!">
        <x-parts-purchase-fields :$form :$suppliers :$picked :$found :search="$partSearch" :$accounts :$totals />
    </x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
