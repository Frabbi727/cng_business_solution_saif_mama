{{-- CNG contracts as a table, without the block around it. Hide the customer on the customer's own page. --}}
@props(['contracts', 'sums', 'withCustomer' => true])
@if ($contracts->isEmpty())
    <x-empty icon="cng">{{ __('common.no_entries') }}</x-empty>
@else
    <x-list-table>
        <x-slot:head>
            <th scope="col">{{ __('reports.column.contract') }}</th>
            <th scope="col" class="max-sm:hidden">{{ __('money.date') }}</th>
            @if ($withCustomer)<th scope="col">{{ __('people.customer') }}</th>@endif
            <th scope="col" class="max-lg:hidden">{{ __('menu.cng') }}</th>
            <th scope="col" class="max-sm:hidden">{{ __('cng.status') }}</th>
            <th scope="col" class="text-right">{{ __('people.baki') }}</th>
            <th scope="col" class="max-sm:hidden"><span class="sr-only">{{ __('common.actions') }}</span></th>
        </x-slot:head>
        @foreach ($contracts as $contract)
            @php($owes = ! App\Support\Money::isZero($sums[$contract->id]['due']))
            <tr wire:key="contract-{{ $contract->id }}">
                <td>
                    <a href="{{ route('cng.contracts.show', $contract) }}" @class(['font-medium whitespace-nowrap text-brand-dark hover:underline', 'line-through' => $contract->isCancelled()])>{{ $contract->contract_no }}</a>
                    <p class="text-sm text-mute sm:hidden">{{ $contract->date->format('d/m/Y') }}</p>
                </td>
                <td class="whitespace-nowrap text-mute tabular-nums max-sm:hidden">{{ $contract->date->format('d/m/Y') }}</td>
                @if ($withCustomer)<td class="break-words">{{ $contract->customer->name }}</td>@endif
                <td class="break-words max-lg:hidden">{{ $contract->unit->name() }}<span class="block text-sm text-mute">{{ $contract->unit->chassis_no }}</span></td>
                <td class="max-sm:hidden"><x-badge :tone="$contract->status->tone()">{{ $contract->status->label() }}</x-badge></td>
                <td @class(['text-right whitespace-nowrap tabular-nums', 'font-semibold text-act-pay' => $owes, 'text-mute' => ! $owes])>{{ App\Support\Money::format($sums[$contract->id]['due']) }}</td>
                <td class="w-px py-1! max-sm:hidden"><div class="flex justify-end">
                    <x-icon-button icon="eye" :href="route('cng.contracts.show', $contract)" :label="__('common.view').' '.$contract->contract_no" />
                    @unless ($contract->isCancelled())<x-icon-button icon="print" :href="route('print.contracts', $contract)" :label="__('common.print').' '.$contract->contract_no" />@endunless
                </div></td>
            </tr>
        @endforeach
    </x-list-table>
@endif
