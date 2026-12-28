<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name') }}</title>
    <script>if (localStorage.getItem('menu') === 'mini') document.documentElement.classList.add('menu-mini')</script>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="lg:flex">
    <x-side-menu />
    <div class="min-w-0 flex-1">
        <header class="sticky top-0 z-20 flex items-center gap-3 border-b border-line bg-white px-4 py-2">
            <button type="button" id="menu-toggle" aria-label="{{ __('menu.toggle') }}" aria-controls="side-menu" aria-expanded="false" class="grid size-control shrink-0 place-items-center rounded-md hover:bg-page"><x-icon name="menu" /></button>
            @isset ($back)<x-icon-button icon="back" :href="$back" :label="__('common.back')" class="-mx-1" />@endisset
            <h1 class="min-w-0 flex-1 truncate text-lg font-semibold">{{ $heading ?? $title ?? '' }}</h1>
            <x-reminder-bell />
            <x-language-switch />
            <div class="hidden text-right leading-tight sm:block">
                <p class="text-sm font-medium">{{ auth()->user()->name }}</p>
                <p class="text-xs text-mute">{{ auth()->user()->role->label() }}</p>
            </div>
        </header>
        <main class="mx-auto flex max-w-7xl flex-col gap-4 p-4 lg:px-6 lg:py-5">{{ $slot }}</main>
    </div>
    <div x-data="{ message: '', timer: null, show(text) { this.message = text; clearTimeout(this.timer); this.timer = setTimeout(() => this.message = '', 4000) } }"
        @if (session('toast')) x-init="show(@js(session('toast')))" @endif x-on:toast.window="show($event.detail.message)"
        role="status" class="pointer-events-none fixed inset-x-4 bottom-6 z-50 flex justify-center">
        <p x-show="message" x-text="message" x-cloak class="rounded-lg bg-ink px-5 py-3 font-medium text-white shadow-lg"></p>
    </div>
</body>
</html>
