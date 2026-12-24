{{-- An A4 bill. The browser's own print window prints it or saves it as PDF. --}}
@props(['title', 'heading', 'correctedOn' => null, 'back'])
@php($shop = App\Models\ShopSetting::current())
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @fonts
    @vite(['resources/css/app.css'])
</head>
<body class="print:bg-white">
    <div class="mx-auto flex max-w-3xl flex-wrap gap-3 p-4 print:hidden">
        <x-button onclick="window.print()">{{ __('common.print') }}</x-button>
        <x-button variant="plain" :href="$back">{{ __('common.back') }}</x-button>
    </div>
    <main class="mx-auto flex max-w-3xl flex-col gap-4 bg-white p-6 print:max-w-none print:p-0 print:text-sm">
        <x-bill-header />
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h1 class="text-xl font-bold">{{ $heading }}</h1>
            @if ($correctedOn)<p class="font-semibold">{{ __('cng.corrected_on', ['date' => $correctedOn->format('d/m/Y')]) }}</p>@endif
        </div>
        {{ $slot }}
        @if ($shop->bill_footer)<p class="border-t border-line pt-3 text-center break-words">{{ $shop->bill_footer }}</p>@endif
    </main>
</body>
</html>
