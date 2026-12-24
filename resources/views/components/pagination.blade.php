{{-- Use as $items->links('components.pagination') --}}
@if ($paginator->total() > 0)
    <nav class="mt-4 flex items-center justify-between gap-3" aria-label="{{ __('pagination.label') }}">
        <p class="text-sm text-mute">{{ __('pagination.showing', ['from' => $paginator->firstItem() ?? 0, 'to' => $paginator->lastItem() ?? 0, 'total' => $paginator->total()]) }}</p>
        @if ($paginator->hasPages())
            <div class="flex gap-2">
                <x-button variant="plain" wire:click="previousPage('{{ $paginator->getPageName() }}')" :disabled="$paginator->onFirstPage()">{{ __('pagination.previous') }}</x-button>
                <x-button variant="plain" wire:click="nextPage('{{ $paginator->getPageName() }}')" :disabled="! $paginator->hasMorePages()">{{ __('pagination.next') }}</x-button>
            </div>
        @endif
    </nav>
@endif
