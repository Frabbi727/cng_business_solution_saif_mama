<div>
    <x-form-page :button="__('cng.sell')" class="max-w-4xl!">
        <x-sale-fields :$form :$unit :$units :$customer :$customers :$discountTypes :$terms :$total :$kisti :$isKisti :$accounts />
    </x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
