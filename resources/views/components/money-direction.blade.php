{{-- Chooses what happened, with money going out kept apart from money coming in. Pass out and in as value => label. --}}
@props(['name', 'label', 'out', 'in'])
<fieldset>
    <legend class="mb-2 text-sm font-medium text-mute">{{ $label }}</legend>
    <div class="grid gap-x-3 gap-y-4 sm:grid-cols-2">
        @foreach (['out' => $out, 'in' => $in] as $way => $choices)
            <div role="group" aria-labelledby="{{ $name }}-{{ $way }}" class="flex flex-col gap-2">
                <p id="{{ $name }}-{{ $way }}" @class(['flex items-center gap-1.5 text-sm font-medium', 'text-act-pay' => $way === 'out', 'text-brand-dark' => $way === 'in'])>
                    <x-icon :name="$way" class="size-4" />{{ __($way === 'out' ? 'money.goes_out' : 'money.comes_in') }}
                </p>
                @foreach ($choices as $value => $text)
                    <label wire:key="{{ $name }}-{{ $value }}" @class(['flex min-h-12 cursor-pointer items-center gap-3 rounded-lg border border-line px-3 font-medium hover:bg-page has-focus-visible:outline-2 has-focus-visible:outline-offset-1 has-focus-visible:outline-focus',
                        'has-checked:border-act-pay has-checked:bg-act-pay/5 has-checked:text-act-pay' => $way === 'out', 'has-checked:border-brand has-checked:bg-brand-pale has-checked:text-brand-dark' => $way === 'in'])>
                        <input type="radio" wire:model.live="{{ $name }}" value="{{ $value }}" @class(['size-4.5 shrink-0', 'accent-act-pay' => $way === 'out', 'accent-brand' => $way === 'in'])>{{ $text }}
                    </label>
                @endforeach
            </div>
        @endforeach
    </div>
    @error($name) <p role="alert" class="mt-2 text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
</fieldset>
