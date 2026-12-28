{{-- One labelled input. Pass options for a select, reads to show a typed amount with its commas, or a slot for any other control. --}}
@props(['name', 'label', 'type' => 'text', 'hint' => null, 'options' => null, 'reads' => false])
@php
    $describedBy = trim(($hint ? $name.'-hint ' : '').($errors->has($name) ? $name.'-error' : ''));
    $control = $attributes->merge([
        'id' => $name,
        ...($attributes->whereStartsWith('wire:model')->isEmpty() ? ['wire:model' => $name] : []),
        'aria-describedby' => $describedBy ?: null,
        'aria-invalid' => $errors->has($name) ? 'true' : null,
    ])->class('min-h-control w-full rounded-md border bg-white px-3 '.($errors->has($name) ? 'border-act-pay' : 'border-field'));
@endphp
<div class="flex flex-col gap-1">
    <div class="flex items-baseline justify-between gap-3">
        <label for="{{ $attributes->get('id', $name) }}" class="text-sm font-medium text-mute">{{ $label }}</label>
        @if ($reads)<span wire:ignore x-data x-text="$taka($wire.$get(@js($name)))" class="shrink-0 text-sm font-semibold text-brand-dark tabular-nums"></span>@endif
    </div>
    @if ($options !== null)
        <select {{ $control->class('text-ellipsis') }}>
            @foreach ($options as $value => $text)
                <option value="{{ $value }}">{{ $text }}</option>
            @endforeach
        </select>
    @elseif ($type === 'textarea')
        <textarea {{ $control->merge(['rows' => 3])->class('py-2') }}></textarea>
    @else
        <input type="{{ $type }}" {{ $control }}>
    @endif
    @if ($hint)
        <p id="{{ $name }}-hint" class="text-sm text-mute">{{ $hint }}</p>
    @endif
    @error($name)
        <p id="{{ $name }}-error" role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p>
    @enderror
</div>
