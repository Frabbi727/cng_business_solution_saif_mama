{{-- One part of the page for buying a product. Each has its own colour: blue is what is there, green is what is bought, orange is the selling price. --}}
@props(['tone', 'icon', 'title'])
<section {{ $attributes->class('overflow-hidden rounded-lg border border-line bg-white') }}>
    <h2 @class([
        'flex items-center gap-2.5 px-4 py-2.5 text-lg font-semibold text-ink',
        'bg-act-receive/10' => $tone === 'stock',
        'bg-brand-pale' => $tone === 'buy',
        'bg-act-sell/10' => $tone === 'price',
    ])>
        <x-icon :name="$icon" @class(['text-act-receive' => $tone === 'stock', 'text-act-buy' => $tone === 'buy', 'text-act-sell' => $tone === 'price']) />{{ $title }}
    </h2>
    <div class="flex flex-col gap-4 p-4">{{ $slot }}</div>
</section>
