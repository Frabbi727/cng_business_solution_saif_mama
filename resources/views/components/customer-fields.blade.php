{{-- The boxes for a new or changed customer. Pass prefix when they sit inside a bigger form. --}}
@props(['prefix' => 'form'])
<div {{ $attributes->class('grid gap-4 sm:grid-cols-2') }}>
    <x-field :name="$prefix.'.name'" :label="__('settings.name')" maxlength="80" autocomplete="off" />
    <x-field :name="$prefix.'.phone'" type="tel" :label="__('people.phone')" maxlength="20" autocomplete="off" />
    <x-field :name="$prefix.'.nid'" :label="__('people.nid')" :hint="__('people.nid_hint')" inputmode="numeric" maxlength="30" autocomplete="off" />
    <x-field :name="$prefix.'.address'" :label="__('people.address')" maxlength="200" autocomplete="off" />
    <x-field :name="$prefix.'.guarantor_name'" :label="__('people.guarantor_name')" maxlength="80" autocomplete="off" />
    <x-field :name="$prefix.'.guarantor_phone'" type="tel" :label="__('people.guarantor_phone')" maxlength="20" autocomplete="off" />
</div>
