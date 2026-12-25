{{-- A button that is only an icon. The label is read aloud and shown on hover. --}}
@props(['icon', 'label'])
<button {{ $attributes->merge(['type' => 'button', 'aria-label' => $label, 'title' => $label])->class('relative grid size-control shrink-0 place-items-center rounded-md text-mute hover:bg-page hover:text-ink disabled:opacity-50') }}><x-icon :name="$icon" class="size-4.5" />{{ $slot }}</button>
