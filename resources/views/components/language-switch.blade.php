<form method="post" action="{{ route('language') }}" {{ $attributes->class('flex rounded-md border border-line bg-white p-0.5') }} aria-label="{{ __('common.language') }}">
    @csrf
    @foreach (App\Http\Middleware\SetLocale::LOCALES as $locale => $name)
        <button type="submit" name="locale" value="{{ $locale }}" lang="{{ $locale }}" aria-pressed="{{ app()->getLocale() === $locale ? 'true' : 'false' }}"
            class="min-h-8 pointer-coarse:min-h-control rounded px-2.5 text-sm font-medium text-mute aria-pressed:bg-page aria-pressed:text-ink">{{ $name }}</button>
    @endforeach
</form>
