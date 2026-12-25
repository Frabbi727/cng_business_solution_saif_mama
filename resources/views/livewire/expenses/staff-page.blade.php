<x-panel :rows="$staff">
    <x-slot:toolbar><x-button :href="route('expenses.staff.new')" class="max-sm:w-full sm:ml-auto"><x-icon name="plus" />{{ __('expenses.add_staff') }}</x-button></x-slot:toolbar>
    @if ($staff->isEmpty())
        <x-empty icon="people">{{ __('common.no_entries') }}</x-empty>
    @else
        <x-list-table>
            <x-slot:head>
                <th scope="col">{{ __('settings.name') }}</th>
                <th scope="col" class="max-sm:hidden">{{ __('people.phone') }}</th>
                <th scope="col" class="text-right">{{ __('expenses.open_advance') }}</th>
                <th scope="col" class="max-sm:hidden"><span class="sr-only">{{ __('common.actions') }}</span></th>
            </x-slot:head>
            @foreach ($staff as $member)
                @php($isClear = App\Support\Money::isZero($balances[$member->id]))
                <tr wire:key="staff-{{ $member->id }}">
                    <td>
                        <a href="{{ route('expenses.staff.show', $member) }}" class="font-medium break-words text-brand-dark hover:underline">{{ $member->name }}</a>
                        @unless ($member->is_active)<x-badge class="ml-2">{{ __('settings.off') }}</x-badge>@endunless
                        <p class="text-sm text-mute tabular-nums sm:hidden">{{ $member->phone }}</p>
                    </td>
                    <td class="whitespace-nowrap tabular-nums max-sm:hidden">{{ $member->phone }}</td>
                    <td @class(['text-right whitespace-nowrap tabular-nums', 'font-semibold' => ! $isClear, 'text-mute' => $isClear])>{{ App\Support\Money::format($balances[$member->id]) }}</td>
                    <td class="w-px py-1! max-sm:hidden"><div class="flex justify-end">
                        @if ($member->is_active)<x-icon-button icon="money" :href="route('expenses.advances.new', ['staff' => $member->id])" :label="__('expenses.give_advance').': '.$member->name" />@endif
                        <x-icon-button icon="eye" :href="route('expenses.staff.show', $member)" :label="__('common.view').' '.$member->name" />
                        <x-icon-button icon="edit" :href="route('expenses.staff.edit', $member)" :label="__('settings.edit').' '.$member->name" />
                    </div></td>
                </tr>
            @endforeach
        </x-list-table>
    @endif
</x-panel>
