{{-- The less common actions of a record, behind one icon. Put x-menu-item in the slot. --}}
<details x-data x-on:click.outside="$el.open = false" x-on:keydown.escape="$el.open = false" x-on:click="if ($event.target.closest('button')) $el.open = false" class="relative">
    <summary aria-label="{{ __('common.actions') }}" title="{{ __('common.actions') }}" class="grid size-control list-none place-items-center rounded-md border border-line text-ink hover:bg-page hover:text-ink [&::-webkit-details-marker]:hidden"><x-icon name="more" class="size-5 stroke-3" /></summary>
    <div class="absolute right-0 z-10 mt-1 w-60 rounded-lg border border-line bg-white p-1 shadow-lg max-sm:right-auto max-sm:left-0">{{ $slot }}</div>
</details>
