{{-- How the due, the interest and the kisti of a sale are worked out, step by step. Give it the plan of App\Livewire\Concerns\HasSaleForm. --}}
@props(['plan', 'terms', 'total'])
@use('App\Support\Money')
<div class="border-t border-line bg-page/60 p-4" aria-live="polite">
    @if ($plan['kisti'] === null)
        <p class="text-mute">{{ $plan['problem'] }}</p>
    @else
        <h3 class="mb-3 font-semibold">{{ __('cng.how_worked_out') }}</h3>
        <x-money-bar :parts="['received' => $terms['down_payment'], 'principal' => $terms['principal'], 'interest' => $terms['interest_total']]" class="mb-3" />
        <dl>
            <x-sheet-line :label="__('cng.net_price')" :value="Money::sub($terms['sale_price'], $terms['discount_amount'])" />
            <x-sheet-line :label="__('cng.down_payment')" :value="$terms['down_payment']" sign="−" part="received" />
            <x-sheet-line :label="__('cng.principal')" :value="$terms['principal']" sign="=" part="principal" strong />
            <x-sheet-line :label="__('cng.interest')" :value="$terms['interest_total']" sign="+" part="interest">{{ $plan['interest'] }}</x-sheet-line>
            <x-sheet-line :label="__('cng.total_payable')" :value="$total" sign="=" strong />
            <div class="mt-2 flex items-center justify-between gap-4 rounded-md bg-brand-pale px-3 py-2 text-brand-dark">
                <dt class="min-w-0 font-semibold">{{ __('cng.monthly_kisti') }}<span class="block text-sm font-normal tabular-nums">{{ $plan['kisti'] }}</span></dt>
                <dd class="text-xl font-bold whitespace-nowrap tabular-nums">{{ Money::format($plan['first']) }}</dd>
            </div>
        </dl>
        @if ($plan['rows'] !== [])
            <details class="mt-2" wire:ignore.self>
                <summary class="py-1.5 font-medium text-brand-dark">{{ __('cng.all_kisti', ['count' => count($plan['rows'])]) }}</summary>
                <ol class="max-h-72 divide-y divide-line overflow-y-auto">
                    @foreach ($plan['rows'] as $row)
                        <li wire:key="kisti-{{ $row['number'] }}" class="flex justify-between gap-4 py-1.5 tabular-nums"><span><span class="inline-block w-8 text-mute">{{ $row['number'] }}</span>{{ Carbon\CarbonImmutable::parse($row['due_date'])->format('d/m/Y') }}</span><span>{{ Money::format($row['amount']) }}</span></li>
                    @endforeach
                </ol>
            </details>
        @endif
    @endif
</div>
