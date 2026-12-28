<div class="flex flex-col gap-4">
    <x-item-error />
    <x-panel>
        <x-slot:toolbar>
            <dl class="flex items-baseline gap-2 self-center max-sm:w-full max-sm:justify-between"><dt class="text-mute">{{ __('money.total_in_hand') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ App\Support\Money::format($total) }}</dd></dl>
            <x-button :href="route('money.accounts.new')" class="max-sm:w-full sm:ml-auto"><x-icon name="plus" />{{ __('money.add_account') }}</x-button>
        </x-slot:toolbar>
        <x-list-table>
            <x-slot:head>
                <th scope="col">{{ __('settings.name') }}</th>
                <th scope="col" class="max-sm:hidden">{{ __('money.account_type') }}</th>
                <th scope="col" class="max-lg:hidden">{{ __('money.account_number') }}</th>
                <th scope="col" class="text-right">{{ __('people.balance') }}</th>
                <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
            </x-slot:head>
            @foreach ($accounts as ['account' => $account, 'balance' => $balance])
                <tr wire:key="account-{{ $account->id }}">
                    <td>
                        <a href="{{ route('money.accounts.statement', $account) }}" title="{{ __('money.statement') }}" class="font-medium break-words text-brand-dark hover:underline">{{ $account->name }}</a>
                        @unless ($account->is_active)<x-badge class="ml-2">{{ __('settings.off') }}</x-badge>@endunless
                        <p class="text-sm text-mute sm:hidden">{{ $account->type->label() }}</p>
                    </td>
                    <td class="text-mute max-sm:hidden">{{ $account->type->label() }}</td>
                    <td class="break-words text-mute max-lg:hidden">{{ collect([$account->bank_name, $account->branch, $account->account_number])->filter()->join(', ') }}</td>
                    <td @class(['text-right font-semibold whitespace-nowrap tabular-nums', 'text-act-pay' => str_starts_with($balance, '-')])>{{ App\Support\Money::format($balance) }}</td>
                    <td class="w-px py-1!"><div class="flex justify-end">
                        <x-icon-button icon="list" :href="route('money.accounts.statement', $account)" :label="__('money.statement').' '.$account->name" />
                        <x-icon-button icon="edit" :href="route('money.accounts.edit', $account)" :label="__('settings.edit').' '.$account->name" />
                        <x-icon-button icon="power" wire:click="askToToggle({{ $account->id }})" :label="($account->is_active ? __('settings.switch_off') : __('settings.switch_on')).' '.$account->name" />
                    </div></td>
                </tr>
            @endforeach
        </x-list-table>
    </x-panel>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
