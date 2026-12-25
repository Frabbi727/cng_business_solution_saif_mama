{{-- What one tab of x-tabs shows. Mark the first one, so it is there before the script runs. --}}
@props(['name', 'first' => false])
<div role="tabpanel" id="panel-{{ $name }}" aria-labelledby="tab-{{ $name }}" x-show="tab === @js($name)" @unless ($first) x-cloak @endunless {{ $attributes->class('flex flex-col gap-4') }}>{{ $slot }}</div>
