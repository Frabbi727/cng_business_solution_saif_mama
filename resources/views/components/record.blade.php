{{-- The page of one customer, supplier, product or bill: who or what it is, its figures, what can be done, and tabs for the rest. --}}
@props(['name', 'title', 'tabs' => [], 'off' => false, 'state' => null, 'tone' => 'quiet', 'about' => null, 'figures' => null, 'meter' => null, 'actions' => null, 'notice' => null])
<x-tabs :$name :$tabs>
    <x-slot:head>
        <div class="flex flex-col gap-3 p-4 sm:px-5">
            <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                    <h2 class="text-2xl font-semibold break-words">{{ $title }}</h2>
                    @if ($off)<x-badge>{{ __('settings.off') }}</x-badge>@elseif ($state)<x-badge :$tone>{{ $state }}</x-badge>@endif
                </div>
                @if ($actions)<div class="flex flex-wrap items-center gap-2 max-sm:order-last max-sm:w-full">{{ $actions }}</div>@endif
            </div>
            @if ($about)<div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-mute">{{ $about }}</div>@endif
        </div>
        @if ($notice)<div class="px-4 pb-4 sm:px-5">{{ $notice }}</div>@endif
        @if ($figures)<dl class="grid grid-cols-2 gap-x-6 gap-y-3 border-t border-line px-4 py-3 sm:flex sm:flex-wrap sm:gap-x-12 sm:px-5">{{ $figures }}</dl>@endif
        @if ($meter)<div class="px-4 pb-4 sm:px-5">{{ $meter }}</div>@endif
    </x-slot:head>
    {{ $slot }}
</x-tabs>
