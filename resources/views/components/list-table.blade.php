{{-- A list as a table. Pass the headings as th cells in the head slot, the rows as tr, and any totals in the foot slot. --}}
@props(['head', 'foot' => null])
<div class="overflow-x-auto">
    <table {{ $attributes->class('w-full text-left [&_td]:px-4 max-sm:[&_td]:px-3 [&_td]:py-2.5 [&_td]:align-middle [&_th]:px-4 max-sm:[&_th]:px-3 [&_th]:py-2 [&_th]:font-medium [&_th]:whitespace-nowrap') }}>
        <thead class="border-b border-line bg-page text-sm text-mute"><tr>{{ $head }}</tr></thead>
        <tbody class="divide-y divide-line [&>tr:hover]:bg-page">{{ $slot }}</tbody>
        @if ($foot)<tfoot class="border-t-2 border-ink font-semibold"><tr>{{ $foot }}</tr></tfoot>@endif
    </table>
</div>
