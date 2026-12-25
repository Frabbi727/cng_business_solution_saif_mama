{{-- Tabs that change without asking the server. Pass tabs as name => label, or name => [label, count], and put an x-tab-panel for each in the slot. --}}
@props(['name', 'tabs', 'head' => null])
@php($first = array_key_first($tabs))
<div {{ $attributes->class('flex flex-col gap-4') }}
    @if ($tabs) x-data="{ tab: $persist(@js($first)).as(@js('tab-'.$name)).using(sessionStorage) }" x-init="if (! @js(array_keys($tabs)).includes(tab)) tab = @js($first)" @endif>
    <div @class(['rounded-lg border border-line bg-white' => $head])>
        {{ $head }}
        @if ($tabs)
            <div role="tablist" @class(['tab-list', 'border-t border-line px-2' => $head, 'border-b border-line' => ! $head])
                x-on:keydown.right.prevent="($event.target.nextElementSibling ?? $el.firstElementChild).click(); $nextTick(() => $el.querySelector('[aria-selected=true]').focus())"
                x-on:keydown.left.prevent="($event.target.previousElementSibling ?? $el.lastElementChild).click(); $nextTick(() => $el.querySelector('[aria-selected=true]').focus())">
                @foreach ($tabs as $key => $label)
                    <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" aria-selected="{{ $key === $first ? 'true' : 'false' }}" x-bind:aria-selected="tab === @js($key)" x-bind:tabindex="tab === @js($key) ? 0 : -1" x-on:click="tab = @js($key)" class="tab">
                        {{ is_array($label) ? $label[0] : $label }}@if (is_array($label) && $label[1] > 0)<span class="tab-count">{{ $label[1] }}</span>@endif
                    </button>
                @endforeach
            </div>
        @endif
    </div>
    {{ $slot }}
</div>
