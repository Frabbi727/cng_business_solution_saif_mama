@php($owes = App\Support\Money::compare($balance, '0') >= 0)
<div class="flex flex-col gap-4">
    <x-item-error />
    <x-record name="supplier" :title="$supplier->name" :off="! $supplier->is_active">
        <x-slot:about>
            @if ($supplier->phone)<x-about-line icon="phone" :href="'tel:'.$supplier->phone">{{ $supplier->phone }}</x-about-line>@endif
            @if ($supplier->address)<x-about-line icon="pin">{{ $supplier->address }}</x-about-line>@endif
        </x-slot:about>
        <x-slot:actions>
            <x-button :href="route('money.pay', ['supplier' => $supplier->id])"><x-icon name="money" />{{ __('people.pay') }}</x-button>
            <x-button variant="plain" :href="route('parts.supplier-returns.new', ['supplier' => $supplier->id])"><x-icon name="undo" />{{ __('parts.new_supplier_return') }}</x-button>
            <x-person-buttons :person="$supplier" :edit="route('people.suppliers.edit', $supplier)" />
        </x-slot:actions>
        <x-slot:figures>
            <x-figure :label="$owes ? __('people.dena') : __('people.advance')" :value="App\Support\Money::format(ltrim($balance, '-'))" :tone="App\Support\Money::isZero($balance) ? '' : ($owes ? 'bad' : 'good')" />
        </x-slot:figures>
        <x-party-history :$history :title="__('people.history')" :added="__('people.dena_added')" :taken="__('people.dena_paid')" />
    </x-record>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
