{{-- The boxes for a new or changed product. Pair with the HasPartForm trait. --}}
@props(['choices', 'code' => false])
<div {{ $attributes->class('grid gap-4 sm:grid-cols-2') }}>
    <x-field name="form.name" :label="__('settings.name')" maxlength="80" autocomplete="off" />
    <x-field name="form.category_id" :label="__('parts.category')" :options="$choices['categories']" />
    <x-field name="form.brand_id" :label="__('cng.brand')" :options="$choices['brands']" />
    <x-field name="form.unit_id" :label="__('parts.unit')" :options="$choices['units']" />
    <x-field name="form.grade" :label="__('parts.grade')" maxlength="40" autocomplete="off" />
    <x-field name="form.size" :label="__('parts.size')" maxlength="40" autocomplete="off" />
    {{-- A new product gets its code by itself. It can be changed later, for the barcode of the company. --}}
    @if ($code)<x-field name="form.code" :label="__('parts.code')" :hint="__('parts.code_hint')" maxlength="40" autocomplete="off" x-on:keydown.enter.prevent="" />@endif
    <x-money-field name="form.sale_price" :label="__('parts.sale_price')" />
    <x-field name="form.min_stock" :label="__('parts.min_stock')" :hint="__('parts.min_stock_hint')" inputmode="decimal" autocomplete="off" />
</div>
