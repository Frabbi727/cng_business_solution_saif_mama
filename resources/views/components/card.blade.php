@props(['title' => null])
<section {{ $attributes->class('rounded-xl border border-line bg-white p-4 sm:p-5') }}>
    @if ($title)
        <h2 class="mb-3 text-lg font-semibold">{{ $title }}</h2>
    @endif
    {{ $slot }}
</section>
