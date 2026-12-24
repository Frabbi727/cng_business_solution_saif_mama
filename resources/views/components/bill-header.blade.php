{{-- Always reads the current shop details. Without a logo the text simply starts at the left. --}}
@php($shop = App\Models\ShopSetting::current())
<header {{ $attributes->class('flex items-center gap-4 border-b-2 border-ink pb-3') }}>
    @if ($shop->show_logo && $shop->logo_path)
        <img src="{{ $shop->logoUrl() }}" alt="" class="max-h-20 max-w-32 object-contain">
    @endif
    <div class="min-w-0 break-words">
        <p class="text-2xl font-bold">{{ $shop->name }}</p>
        @if ($shop->address)<p>{{ $shop->address }}</p>@endif
        @if ($shop->phone || $shop->second_phone || $shop->email)
            <p class="text-sm">{{ collect([$shop->phone, $shop->second_phone, $shop->email])->filter()->join(' | ') }}</p>
        @endif
    </div>
</header>
