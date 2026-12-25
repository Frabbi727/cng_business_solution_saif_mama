<div class="flex flex-col gap-4">
    <x-card>
        @if ($staff->isEmpty())
            <x-empty>{{ __('filters.no_rows') }}</x-empty>
        @else
            <ul class="divide-y divide-line">
                @foreach ($staff as $member)
                    <li wire:key="staff-{{ $member->id }}" class="flex items-center justify-between gap-4 py-3">
                        <div class="min-w-0"><a href="{{ route('expenses.staff.show', $member) }}" @class(['font-medium break-words text-brand-dark underline', 'line-through' => ! $member->is_active])>{{ $member->name }}</a><p class="text-sm text-mute">{{ $member->phone }}</p></div>
                        <p class="whitespace-nowrap tabular-nums"><span class="text-sm text-mute">{{ __('people.advance') }}</span> <span class="font-semibold">{{ App\Support\Money::format($balances[$member->id]) }}</span></p>
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $staff->links('components.pagination') }}
    </x-card>
    <x-card :title="__('expenses.add_staff')" class="max-w-3xl">
        <form wire:submit="save" class="flex flex-col gap-4">
            <x-staff-fields />
            <div><x-button type="submit">{{ __('common.save') }}</x-button></div>
        </form>
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
