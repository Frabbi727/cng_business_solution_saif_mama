{{-- One white block of a page: an optional heading and toolbar, a table, and the page buttons under it. --}}
@props(['title' => null, 'rows' => null, 'toolbar' => null, 'actions' => null])
<section {{ $attributes->class('overflow-hidden rounded-lg border border-line bg-white') }}>
    @if ($title || $actions)
        <div class="flex min-h-14 flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-line px-4 py-2.5">
            <h2 class="font-semibold">{{ $title }}</h2>
            @if ($actions)<div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>@endif
        </div>
    @endif
    @if ($toolbar)<div class="flex flex-wrap items-end gap-3 border-b border-line p-3 sm:px-4">{{ $toolbar }}</div>@endif
    {{ $slot }}
    @if ($rows && $rows->total() > 0)<div class="border-t border-line px-4 pb-3">{{ $rows->links('components.pagination') }}</div>@endif
</section>
