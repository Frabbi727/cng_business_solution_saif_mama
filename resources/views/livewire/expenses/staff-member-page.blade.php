<div class="flex flex-col gap-4">
    <x-item-error />
    <x-record name="staff" :title="$staff->name" :off="! $staff->is_active">
        <x-slot:about>@if ($staff->phone)<x-about-line icon="phone" :href="'tel:'.$staff->phone">{{ $staff->phone }}</x-about-line>@endif</x-slot:about>
        <x-slot:actions>
            @if ($staff->is_active)<x-button :href="route('expenses.advances.new', ['staff' => $staff->id])"><x-icon name="money" />{{ __('expenses.give_advance') }}</x-button>@endif
            <x-person-buttons :person="$staff" :edit="route('expenses.staff.edit', $staff)" />
        </x-slot:actions>
        <x-slot:figures><x-figure :label="__('expenses.open_advance')" :value="App\Support\Money::format($open)" /></x-slot:figures>
        <x-party-history :$history :title="__('filters.history')" :added="__('expenses.given')" :taken="__('expenses.taken_off')" :balance-label="__('expenses.open_advance')" />
    </x-record>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
