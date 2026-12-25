{{-- One detail under the name of a record, such as a phone number or an address. --}}
@props(['icon', 'href' => null])
<span {{ $attributes->class('inline-flex min-w-0 items-center gap-1.5') }}><x-icon :name="$icon" class="size-4" />@if ($href)<a href="{{ $href }}" class="break-words text-ink hover:underline">{{ $slot }}</a>@else<span class="break-words">{{ $slot }}</span>@endif</span>
