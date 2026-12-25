{{-- Everything after the sale, in order. Only the owner gets links to correct it. --}}
@props(['events'])
@php($isOwner = Gate::allows('owner'))
<ul class="divide-y divide-line">
    @foreach ($events as $event)
        <li wire:key="event-{{ $event->sequence }}" @class(['flex items-center justify-between gap-4 py-3', 'text-mute line-through' => $event->isCancelled()])>
            <div class="min-w-0">
                <time datetime="{{ $event->date->toDateString() }}" class="text-sm text-mute">{{ $event->date->format('d/m/Y') }}</time>
                <p class="font-medium break-words">@can('owner')<a href="{{ $event->correctionUrl() }}" class="text-brand-dark hover:underline">{{ $event->entryTitle() }}</a>@else{{ $event->entryTitle() }}@endcan</p>
                <p class="text-sm break-words text-mute">{{ collect([$event->creator->name, $isOwner || ! $event->hasPrivateNote() ? $event->note : null])->filter()->join(', ') }}</p>
                @if ($event instanceof App\Models\CustomerPayment && ! $event->isCancelled())<a href="{{ route('print.receipts', $event->operation_id) }}" class="inline-flex min-h-control items-center text-brand-dark hover:underline">{{ __('people.print_receipt') }}</a>@endif
                @if ($event instanceof App\Models\PartReturn && ! $event->isCancelled())<a href="{{ route('print.part-returns', $event) }}" class="inline-flex min-h-control items-center text-brand-dark hover:underline">{{ __('parts.print_return') }}</a>@endif
            </div>
            @unless (App\Support\Money::isZero($event->shownAmount()) || (! $isOwner && $event->hasPrivateAmount()))<p class="font-semibold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($event->shownAmount()) }}</p>@endunless
        </li>
    @endforeach
</ul>
