<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name') }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-brand-dark">
    <main class="mx-auto flex min-h-dvh w-[min(26rem,calc(100vw-2rem))] flex-col justify-center gap-5 py-8">
        <p class="text-center text-3xl font-bold text-white">{{ App\Models\ShopSetting::current()->name }}</p>
        <div class="rounded-xl bg-white p-6">{{ $slot }}</div>
        <x-language-switch class="self-center" />
    </main>
</body>
</html>
