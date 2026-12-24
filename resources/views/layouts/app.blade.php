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
        <header class="sticky top-0 z-20 flex items-center gap-3 border-b border-line bg-white px-4 py-2.5">
            <button type="button" id="menu-toggle" aria-label="{{ __('menu.toggle') }}" aria-controls="side-menu" aria-expanded="false" class="grid size-11 shrink-0 place-items-center rounded-lg border border-line hover:bg-brand-pale"><x-icon name="menu" /></button>
            <h1 class="min-w-0 flex-1 truncate text-xl font-semibold">{{ $title ?? '' }}</h1>
            <x-language-switch />
            <div class="hidden text-right leading-tight sm:block">
                <p class="font-medium">{{ auth()->user()->name }}</p>
                <p class="text-sm text-mute">{{ auth()->user()->role->label() }}</p>
            </div>
        </header>
        <main class="mx-auto flex max-w-6xl flex-col gap-4 p-4 lg:p-6">{{ $slot }}</main>
    </div>
    <div x-data="{ message: '', timer: null }" x-on:toast.window="message = $event.detail.message; clearTimeout(timer); timer = setTimeout(() => message = '', 4000)"
        role="status" class="pointer-events-none fixed inset-x-4 bottom-6 z-50 flex justify-center">
        <p x-show="message" x-text="message" x-cloak class="rounded-lg bg-ink px-5 py-3 font-medium text-white shadow-lg"></p>
    </div>
</body>
</html>
