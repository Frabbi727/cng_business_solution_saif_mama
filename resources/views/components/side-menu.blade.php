@php($menu = App\Support\Menu::for(auth()->user()))
<nav id="side-menu" class="side-menu" aria-label="{{ __('menu.main') }}">
    <p class="menu-text px-5 pt-5 pb-3 text-lg font-bold text-white">{{ App\Models\ShopSetting::current()->name }}</p>
    <div class="flex flex-1 flex-col gap-1 p-2.5">
        @foreach ($menu as $item)
            @if ($item['children'] === [])
                <a href="{{ route($item['route']) }}" title="{{ $item['label'] }}" class="menu-link" @if (request()->routeIs($item['route'])) aria-current="page" @endif>
                    <x-icon :name="$item['icon']" /><span class="menu-text">{{ $item['label'] }}</span>
                </a>
            @else
                <details name="side-menu" class="group" @if (request()->routeIs(...collect($item['children'])->flatMap(fn (array $child): array => [$child['route'], $child['route'].'.*']))) open @endif>
                    <summary title="{{ $item['label'] }}" class="menu-link list-none [&::-webkit-details-marker]:hidden">
                        <x-icon :name="$item['icon']" /><span class="menu-text flex-1">{{ $item['label'] }}</span>
                        <x-icon name="chevron" class="size-4 transition-transform group-open:rotate-90 lg:mini:hidden" />
                    </summary>
                    <div class="mt-1 ml-5 flex flex-col gap-1 border-l border-brand-soft pl-2 lg:mini:hidden">
                        @foreach ($item['children'] as $child)
                            <a href="{{ route($child['route']) }}" class="menu-link" @if (request()->routeIs($child['route'], $child['route'].'.*')) aria-current="page" @endif>{{ $child['label'] }}</a>
                        @endforeach
                    </div>
                </details>
            @endif
        @endforeach
    </div>
    <form method="post" action="{{ route('logout') }}" class="p-2.5">
        @csrf
        <button type="submit" title="{{ __('auth.logout') }}" class="menu-link"><x-icon name="logout" /><span class="menu-text">{{ __('auth.logout') }}</span></button>
    </form>
</nav>
<div class="menu-shade"></div>
