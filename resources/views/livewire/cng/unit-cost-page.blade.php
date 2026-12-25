<div>
    <x-form-page :back="route('cng.stock.show', $unit)">
        <p class="border-b border-line pb-4 font-semibold break-words">{{ $unit->name() }}<span class="block text-sm font-normal text-mute">{{ __('cng.chassis_no') }}: {{ $unit->chassis_no }}</span></p>
        <x-unit-cost-fields :$form :$accounts />
    </x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
