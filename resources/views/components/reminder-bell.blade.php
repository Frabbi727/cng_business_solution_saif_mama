{{-- How many things are late or for today. Leads to the whole list. --}}
@php($count = app(App\Services\Reminders::class)->dueNow(auth()->user())->count())
<x-icon-button icon="bell" :href="route('reminders')" :label="$count === 0 ? __('reminders.title') : __('reminders.bell', ['count' => $count])">
    @if ($count > 0)<span aria-hidden="true" class="absolute top-0.5 right-0.5 grid h-5 min-w-5 place-items-center rounded-full bg-act-pay px-1 text-xs font-bold text-white tabular-nums">{{ $count > 99 ? '99+' : $count }}</span>@endif
</x-icon-button>
