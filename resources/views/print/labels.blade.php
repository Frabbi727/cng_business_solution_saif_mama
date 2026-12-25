{{-- Barcode stickers on A4, three across. The same sticker as many times as asked. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $code }}</title>
    @fonts
    @vite(['resources/css/app.css'])
    <style>@page { size: A4; margin: 8mm }</style>
</head>
<body class="print:bg-white">
    <form method="get" class="mx-auto flex max-w-3xl flex-wrap items-end gap-3 p-4 print:hidden">
        <label class="flex flex-col gap-1 text-sm font-medium">{{ __('parts.how_many_stickers') }}
            <input name="copies" value="{{ $copies }}" inputmode="numeric" autocomplete="off" class="min-h-control w-28 rounded-md border border-field bg-white px-3 text-base tabular-nums">
        </label>
        <x-button type="submit" variant="plain">{{ __('parts.show') }}</x-button>
        <x-button onclick="window.print()"><x-icon name="print" />{{ __('common.print') }}</x-button>
        <x-button variant="plain" :href="$back">{{ __('common.back') }}</x-button>
    </form>
    <main class="mx-auto grid max-w-3xl grid-cols-3 bg-white p-4 max-sm:grid-cols-1 print:max-w-none print:grid-cols-3 print:p-0">
        @for ($copy = 0; $copy < $copies; $copy++)
            <div class="flex h-[34mm] break-inside-avoid flex-col items-center justify-center gap-1 overflow-hidden border border-dashed border-line px-2 text-center">
                <p class="line-clamp-2 text-xs leading-tight font-semibold">{{ $name }}</p>
                <x-barcode :$code height="12mm" bar="0.33mm" />
                <p class="text-sm font-semibold tracking-wide tabular-nums">{{ $code }}</p>
            </div>
        @endfor
    </main>
</body>
</html>
