{{-- A page that enters money: the form, and beside it what was entered before. On a phone the history comes under the form. --}}
@props(['history' => null])
<div @class(['grid items-start gap-4', 'xl:grid-cols-[minmax(0,30rem)_minmax(0,1fr)]' => $history, 'max-w-3xl' => ! $history])>
    <div class="flex min-w-0 flex-col gap-4">{{ $slot }}</div>
    @if ($history)<div class="min-w-0">{{ $history }}</div>@endif
</div>
