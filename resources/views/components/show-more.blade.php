{{-- A long table that starts with its first ten rows. Put x-show="all" on the rows after them. --}}
@props(['count'])
<div x-data="{ all: false }">
    {{ $slot }}
    @if ($count > 10)<button type="button" x-show="! all" x-on:click="all = true" class="min-h-control w-full border-t border-line px-4 font-medium text-brand-dark hover:bg-page">{{ __('common.show_all') }}</button>@endif
</div>
