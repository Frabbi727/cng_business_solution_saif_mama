<div>
    <x-saved-earlier :id="$savedEarlierId" />
    <x-card class="max-w-2xl">
        <form wire:submit="save" class="flex flex-col gap-4">
            <fieldset>
                <legend class="mb-2 font-medium">{{ __('money.what_happened') }}</legend>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($types as $type)
                        <label wire:key="type-{{ $type->value }}" class="flex min-h-12 cursor-pointer items-center gap-3 rounded-lg border border-line px-4 font-medium has-checked:border-brand has-checked:bg-brand has-checked:text-white has-focus-visible:outline-3 has-focus-visible:outline-focus">
                            <input type="radio" wire:model="form.type" value="{{ $type->value }}" class="sr-only">{{ $type->label() }}
                        </label>
                    @endforeach
                </div>
                @error('form.type') <p role="alert" class="mt-1 text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
            </fieldset>
            <x-money-entry-fields :$accounts />
            <x-button type="submit" class="self-start">{{ __('common.save') }}</x-button>
        </form>
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
