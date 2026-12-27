{{-- Shows a whole transaction before it is saved. Pair with askToReview() of the App\Livewire\Concerns\ConfirmsActions trait. One that is already open came back with the Back button, after its answer, so it goes away. --}}
@props(['review', 'token'])
@if ($review)
    <dialog wire:key="review-{{ $token }}" wire:ignore.self x-data x-init="$el.open ? $el.remove() : $el.showModal()"
        x-on:cancel.prevent="$wire.cancelConfirmation()" aria-labelledby="review-title"
        class="m-auto max-h-[calc(100dvh-2rem)] w-[min(34rem,calc(100vw-2rem))] rounded-xl backdrop:bg-black/50">
        <div class="flex max-h-[calc(100dvh-2rem)] flex-col">
            <h2 id="review-title" class="border-b border-line px-5 py-3 text-lg font-semibold">{{ $review['title'] }}</h2>
            <div class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-5 py-4" tabindex="0" role="group" aria-labelledby="review-title">
                @foreach ($review['warnings'] as $warning)
                    <p class="rounded-md bg-sun px-3 py-2 text-sm font-medium text-sun-ink">{{ $warning }}</p>
                @endforeach
                @if ($review['route'] ?? null)<x-money-route :from="$review['route']['from']" :to="$review['route']['to']" :amount="$review['route']['amount']" />@endif
                <dl class="flex flex-wrap gap-x-8 gap-y-2">
                    @foreach ($review['facts'] as $fact)
                        <div class="min-w-0"><dt class="text-sm text-mute">{{ $fact['label'] }}</dt><dd class="font-semibold break-words">{{ $fact['value'] }}</dd></div>
                    @endforeach
                </dl>
                @if ($review['items'])<ul class="divide-y divide-line border-y border-line">
                    @foreach ($review['items'] as $item)
                        <li class="flex items-start justify-between gap-4 py-2">
                            <div class="min-w-0">
                                <p class="font-medium break-words">{{ $item['name'] }}</p>
                                <p class="text-sm text-mute tabular-nums">{{ $item['detail'] }}</p>
                                @if ($item['discount'])<p class="text-sm font-medium text-brand-dark tabular-nums">{{ __('cng.discount') }}: {{ $item['discount'] }}</p>@endif
                            </div>
                            @if ($item['tone'] ?? null)<x-badge :tone="$item['tone']" class="tabular-nums">{{ $item['total'] }}</x-badge>@else<p class="font-semibold whitespace-nowrap tabular-nums">{{ $item['total'] }}</p>@endif
                        </li>
                    @endforeach
                </ul>@endif
                @if ($review['bar'] ?? [])<x-money-bar :parts="$review['bar']" />@endif
                @if ($review['footnote'] ?? null)<p class="text-sm text-mute">{{ $review['footnote'] }}</p>@endif
                <dl class="flex flex-col gap-1">
                    @foreach ($review['sums'] as $sum)
                        <div @class([
                            'flex items-baseline justify-between gap-4',
                            'border-b border-line pb-2 text-lg font-bold' => $sum['tone'] === 'total',
                            'text-brand-dark' => $sum['tone'] === 'less',
                            '-mx-2 rounded-md px-2 py-1.5 font-semibold' => in_array($sum['tone'], ['due', 'change', 'result'], true),
                            'bg-act-pay/10 text-act-pay' => $sum['tone'] === 'due',
                            'bg-sun text-sun-ink' => $sum['tone'] === 'change',
                            'bg-brand-pale text-brand-dark' => $sum['tone'] === 'result',
                        ])><dt class="min-w-0 break-words">@if ($sum['part'] ?? null)<x-money-part :part="$sum['part']" />@endif{{ $sum['label'] }}@if ($sum['detail'] ?? null)<span class="block text-sm font-normal tabular-nums">{{ $sum['detail'] }}</span>@endif</dt><dd class="whitespace-nowrap tabular-nums">{{ $sum['value'] }}</dd></div>
                    @endforeach
                </dl>
            </div>
            <div class="flex gap-3 border-t border-line px-5 py-4">
                <x-button variant="plain" class="flex-1" wire:click="cancelConfirmation" autofocus>{{ __('parts.go_back') }}</x-button>
                <x-button class="flex-1" wire:click="confirmed('{{ $token }}')"><x-icon name="check" />{{ $review['confirm'] }}</x-button>
            </div>
        </div>
    </dialog>
@endif
