<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <dl><dt class="text-sm text-mute">{{ __('money.total_in_hand') }}</dt><dd class="text-2xl font-bold tabular-nums">{{ App\Support\Money::format($total) }}</dd></dl>
        <x-button wire:click="openForm" class="max-sm:w-full"><x-icon name="plus" />{{ __('money.add_account') }}</x-button>
    </div>
    <x-item-error />
    <section class="overflow-hidden rounded-lg border border-line bg-white">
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
                        <a href="{{ route('money.accounts.statement', $account) }}" title="{{ __('money.statement') }}" @class(['font-medium break-words text-brand-dark hover:underline', 'line-through' => ! $account->is_active])>{{ $account->name }}</a>
                        <p class="text-sm text-mute sm:hidden">{{ $account->type->label() }}</p>
                    </td>
                    <td class="text-mute max-sm:hidden">{{ $account->type->label() }}</td>
                    <td class="break-words text-mute max-lg:hidden">{{ collect([$account->bank_name, $account->branch, $account->account_number])->filter()->join(', ') }}</td>
                    <td @class(['text-right font-semibold whitespace-nowrap tabular-nums', 'text-act-pay' => str_starts_with($balance, '-')])>{{ App\Support\Money::format($balance) }}</td>
                    <td class="w-px"><div class="flex justify-end">
                        <x-icon-button icon="edit" wire:click="edit({{ $account->id }})" :label="__('settings.edit').' '.$account->name" />
                        <x-icon-button icon="power" wire:click="askToToggle({{ $account->id }})" :label="($account->is_active ? __('settings.switch_off') : __('settings.switch_on')).' '.$account->name" />
                    </div></td>
                </tr>
            @endforeach
        </x-list-table>
    </section>
    @if ($isFormOpen)
        <x-form-dialog :title="$editingId ? __('money.change_account') : __('money.add_account')">
            <div class="flex flex-col gap-4">
                @unless ($editingId)
                    <x-field name="form.type" :label="__('money.account_type')" :options="$types" wire:model.live="form.type" />
                @endunless
                <x-field name="form.name" :label="__('settings.name')" :hint="__('money.account_name_hint')" maxlength="80" />
                @if ($form['type'] === 'bank')
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-field name="form.bank_name" :label="__('money.bank_name')" maxlength="80" />
                        <x-field name="form.branch" :label="__('money.branch')" maxlength="80" />
                    </div>
                @endif
                @if ($form['type'] !== 'cash')
                    <x-field name="form.account_number" :label="__('money.account_number')" maxlength="40" autocomplete="off" />
                @endif
            </div>
        </x-form-dialog>
    @endif
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
