<div class="flex flex-col gap-4">
    <x-button wire:click="openForm" class="max-sm:w-full sm:self-end"><x-icon name="plus" />{{ __('expenses.add_staff') }}</x-button>
    <section class="overflow-hidden rounded-lg border border-line bg-white">
        @if ($staff->isEmpty())
            <x-empty class="p-4">{{ __('filters.no_rows') }}</x-empty>
        @else
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('settings.name') }}</th>
                    <th scope="col" class="max-sm:hidden">{{ __('people.phone') }}</th>
                    <th scope="col" class="text-right">{{ __('people.advance') }}</th>
                </x-slot:head>
                @foreach ($staff as $member)
                    <tr wire:key="staff-{{ $member->id }}">
                        <td>
                            <a href="{{ route('expenses.staff.show', $member) }}" @class(['font-medium break-words text-brand-dark hover:underline', 'line-through' => ! $member->is_active])>{{ $member->name }}</a>
                            @if ($member->phone)<p class="text-sm text-mute sm:hidden">{{ $member->phone }}</p>@endif
                        </td>
                        <td class="whitespace-nowrap tabular-nums max-sm:hidden">{{ $member->phone }}</td>
                        <td @class(['text-right whitespace-nowrap tabular-nums', 'font-semibold' => ! App\Support\Money::isZero($balances[$member->id]), 'text-mute' => App\Support\Money::isZero($balances[$member->id])])>{{ App\Support\Money::format($balances[$member->id]) }}</td>
                    </tr>
                @endforeach
            </x-list-table>
            <div class="border-t border-line px-4 pb-4">{{ $staff->links('components.pagination') }}</div>
        @endif
    </section>
    @if ($isFormOpen)
        <x-form-dialog :title="__('expenses.add_staff')"><x-staff-fields /></x-form-dialog>
    @endif
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
