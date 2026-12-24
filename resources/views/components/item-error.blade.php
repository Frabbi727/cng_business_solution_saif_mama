{{-- A message about the whole page and not about one box. --}}
@error('item') <p role="alert" {{ $attributes->class('rounded-lg bg-act-pay/10 px-4 py-3 font-medium text-act-pay') }}>{{ $message }}</p> @enderror
