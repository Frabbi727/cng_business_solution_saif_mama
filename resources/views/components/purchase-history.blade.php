{{-- The purchases of one product, newest first. For the owner only. --}}
@props(['purchases', 'unit'])
@use('App\Support\Money')
@if ($purchases->isEmpty())
    <x-empty icon="cart">{{ __('parts.never_bought') }}</x-empty>
@else
    <x-list-table>
        <x-slot:head>
            <th scope="col">{{ __('money.date') }}</th><th scope="col">{{ __('people.supplier') }}</th><th scope="col" class="text-right">{{ __('parts.quantity') }}</th><th scope="col" class="text-right">{{ __('parts.price_each') }}</th>
        </x-slot:head>
        @foreach ($purchases as $item)
            <tr wire:key="purchase-{{ $item->id }}" class="tabular-nums">
                <td class="whitespace-nowrap"><a href="{{ route('parts.purchases.edit', $item->purchase) }}" class="font-medium text-brand-dark hover:underline">{{ $item->purchase->date->format('d/m/Y') }}</a></td>
                <td class="break-words">{{ $item->purchase->supplier->name }}</td>
                <td class="text-right whitespace-nowrap">{{ App\Support\Quantity::format($item->qty) }} <span class="text-mute">{{ $unit }}</span></td>
                <td class="text-right font-bold whitespace-nowrap">{{ __('parts.each', ['amount' => Money::format(App\Services\PurchasePreview::each($item->line_total, $item->qty))]) }}</td>
            </tr>
        @endforeach
    </x-list-table>
@endif
