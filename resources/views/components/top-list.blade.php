{{-- The best few of something, each with a bar for how it compares with the first. Rows are name, address, amount, a note, and whether the note is bad news. --}}
@props(['title', 'rows', 'empty'])
@use('App\Support\Money')
<section class="min-w-0">
    <h3 class="font-semibold">{{ $title }}</h3>
    @if ($rows === [])
        <p class="py-3 text-mute">{{ $empty }}</p>
    @else
        <ol class="mt-1">
            @foreach ($rows as [$name, $address, $amount, $note, $isBad])
                <li class="py-2">
                    <div class="flex items-baseline justify-between gap-3"><a href="{{ $address }}" class="min-w-0 font-medium break-words text-brand-dark hover:underline">{{ $name }}</a><span class="font-bold whitespace-nowrap tabular-nums">{{ Money::format($amount) }}</span></div>
                    <div aria-hidden="true" class="my-1 h-1.5 rounded-full bg-page"><div class="h-full rounded-full bg-brand" style="width: {{ (float) $rows[0][2] > 0 ? round($amount / $rows[0][2] * 100, 1) : 0 }}%"></div></div>
                    <p @class(['text-sm tabular-nums', 'text-act-pay' => $isBad, 'text-mute' => ! $isBad])>{{ $note }}</p>
                </li>
            @endforeach
        </ol>
    @endif
</section>
