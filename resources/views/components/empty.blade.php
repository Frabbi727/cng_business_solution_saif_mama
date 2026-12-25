{{-- Nothing to show. Put a button in the action slot when there is something to do about it. --}}
@props(['icon' => 'list', 'action' => null])
<div {{ $attributes->class('flex flex-col items-center gap-3 px-4 py-10 text-center text-mute') }}>
    <x-icon :name="$icon" class="size-7 opacity-50" />
    <p>{{ $slot }}</p>
    {{ $action }}
</div>
