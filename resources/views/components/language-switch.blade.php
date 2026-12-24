<form method="post" action="{{ route('language') }}" {{ $attributes->class('flex rounded-lg border border-line bg-white p-0.5') }} aria-label="{{ __('common.language') }}">
    @csrf
    @foreach (App\Http\Middleware\SetLocale::LOCALES as $locale => $name)
        <button type="submit" name="locale" value="{{ $locale }}" lang="{{ $locale }}" aria-pressed="{{ app()->getLocale() === $locale ? 'true' : 'false' }}"
            class="min-h-10 rounded-md px-2.5 text-sm font-semibold aria-pressed:bg-brand aria-pressed:text-white">{{ $name }}</button>
    @endforeach
</form>
