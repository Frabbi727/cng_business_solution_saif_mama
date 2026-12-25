{{-- The code of a product or CNG, kept small at the side of its record, with a button to print it as stickers. --}}
@props(['code', 'print'])
<span class="flex items-center gap-2 sm:ml-auto">
    <span class="text-sm tabular-nums"><span class="sr-only">{{ __('parts.code') }}</span> {{ $code }}</span>
    <x-barcode :$code />
    <x-icon-button icon="print" :label="__('parts.print_barcode')" :href="$print" />
</span>
