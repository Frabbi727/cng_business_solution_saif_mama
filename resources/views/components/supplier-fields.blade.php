<div {{ $attributes->class('grid gap-4 sm:grid-cols-2') }}>
    <x-field name="form.name" :label="__('settings.name')" maxlength="80" autocomplete="off" />
    <x-field name="form.phone" type="tel" :label="__('people.phone')" maxlength="20" autocomplete="off" />
    <x-field name="form.address" :label="__('people.address')" maxlength="200" autocomplete="off" />
</div>
