@props(['message'])
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $message }}</title>
    @fonts
    @vite('resources/css/app.css')
</head>
<body>
    <main class="mx-auto flex min-h-dvh max-w-md flex-col items-center justify-center gap-6 p-6 text-center">
        <h1 class="text-2xl font-semibold">{{ $message }}</h1>
        <x-button :href="url('/home')">{{ __('common.back_home') }}</x-button>
    </main>
</body>
</html>
