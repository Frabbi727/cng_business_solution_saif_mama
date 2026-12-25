{{-- Everything after the sale, in order. Only the owner gets links to correct it. --}}
@props(['events'])
@php($isOwner = Gate::allows('owner'))
<x-list-table>
    <x-slot:head>
        <th scope="col" class="max-sm:hidden">{{ __('money.date') }}</th>
        <th scope="col">{{ __('common.entry') }}</th>
        <th scope="col" class="max-md:hidden">{{ __('common.by') }}</th>
        <th scope="col" class="text-right">{{ __('money.amount') }}</th>
        <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
    </x-slot:head>
    @foreach ($events as $event)
        <tr wire:key="event-{{ $event->sequence }}" @class(['text-mute line-through' => $event->isCancelled()])>
            <td class="whitespace-nowrap text-mute tabular-nums max-sm:hidden">{{ $event->date->format('d/m/Y') }}</td>
            <td>
                @can('owner')<a href="{{ $event->correctionUrl() }}" class="font-medium break-words text-brand-dark hover:underline">{{ $event->entryTitle() }}</a>@else<span class="font-medium break-words">{{ $event->entryTitle() }}</span>@endcan
                @if ($event->note && ($isOwner || ! $event->hasPrivateNote()))<p class="text-sm break-words text-mute">{{ $event->note }}</p>@endif
                <p class="text-sm text-mute tabular-nums sm:hidden">{{ $event->date->format('d/m/Y') }}</p>
            </td>
            <td class="text-mute max-md:hidden">{{ $event->creator->name }}</td>
            <td class="text-right font-semibold whitespace-nowrap tabular-nums">@unless (App\Support\Money::isZero($event->shownAmount()) || (! $isOwner && $event->hasPrivateAmount())){{ App\Support\Money::format($event->shownAmount()) }}@endunless</td>
            <x-row-actions>
                @if ($event instanceof App\Models\CustomerPayment && ! $event->isCancelled())<x-icon-button icon="print" :href="route('print.receipts', $event->operation_id)" :label="__('people.print_receipt')" />@endif
                @if ($event instanceof App\Models\PartReturn && ! $event->isCancelled())<x-icon-button icon="print" :href="route('print.part-returns', $event)" :label="__('parts.print_return')" />@endif
            </x-row-actions>
        </tr>
    @endforeach
</x-list-table>
