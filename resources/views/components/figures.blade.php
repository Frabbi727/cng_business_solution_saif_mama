{{-- The totals of a page, side by side. Put x-figure in the slot. --}}
<dl {{ $attributes->class('grid grid-cols-2 gap-x-6 gap-y-3 rounded-lg border border-line bg-white px-4 py-3 sm:flex sm:flex-wrap sm:gap-x-12') }}>{{ $slot }}</dl>
