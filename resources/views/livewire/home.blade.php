@php($pages = collect($menu)->reject(fn ($item) => $item['route'] === 'home')->flatMap(fn ($item) => $item['children'] ?: [$item]))
<div class="flex flex-col gap-4">
    <h2 class="text-2xl font-semibold">{{ __('common.welcome', ['name' => auth()->user()->name]) }}</h2>
    <x-card :title="$pages->isEmpty() ? null : __('common.shortcuts')">
        @if ($pages->isEmpty())
            <x-empty>{{ __('common.nothing_yet') }}</x-empty>
        @else
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
                @foreach ($pages as $page)
                    <a href="{{ route($page['route']) }}" @class(['flex min-h-24 items-end rounded-xl p-4 text-lg font-semibold text-white hover:brightness-90', ['bg-act-buy', 'bg-act-sell', 'bg-act-receive', 'bg-act-pay', 'bg-act-expense', 'bg-act-owner'][$loop->index % 6]])>{{ $page['label'] }}</a>
                @endforeach
            </div>
        @endif
    </x-card>
</div>
