<div class="flex flex-col gap-4">
    <div class="rounded-xl bg-brand-dark p-5 text-white">
        <p>{{ __('money.total_in_hand') }}</p>
        <p class="text-3xl font-bold tabular-nums">{{ App\Support\Money::format($total) }}</p>
    </div>
    @error('item') <p role="alert" class="rounded-lg bg-act-pay/10 px-4 py-3 font-medium text-act-pay">{{ $message }}</p> @enderror
    <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($accounts as ['account' => $account, 'balance' => $balance])
            <li wire:key="account-{{ $account->id }}" class="flex flex-col gap-3 rounded-xl border border-line bg-white p-4">
                <div class="flex items-start justify-between gap-3">
                    <h2 @class(['text-lg font-semibold break-words', 'text-mute line-through' => ! $account->is_active])>{{ $account->name }}</h2>
                    <span class="rounded-md px-2 py-1 text-sm font-semibold text-white {{ ['cash' => 'bg-act-buy', 'bank' => 'bg-act-receive', 'mobile' => 'bg-act-pay'][$account->type->value] }}">{{ $account->type->label() }}</span>
                </div>
                <p @class(['text-2xl font-bold tabular-nums', 'text-act-pay' => str_starts_with($balance, '-')])>{{ App\Support\Money::format($balance) }}</p>
                @if ($account->bank_name || $account->account_number)
                    <p class="text-sm break-words text-mute">{{ collect([$account->bank_name, $account->branch, $account->account_number])->filter()->join(', ') }}</p>
                @endif
                <div class="mt-auto flex flex-wrap gap-2">
                    <x-button class="px-3 text-sm" :href="route('money.accounts.statement', $account)" :aria-label="__('money.statement').' '.$account->name">{{ __('money.statement') }}</x-button>
                    <x-button variant="plain" class="px-3 text-sm" wire:click="edit({{ $account->id }})" :aria-label="__('settings.edit').' '.$account->name">{{ __('settings.edit') }}</x-button>
                    <x-button variant="plain" class="px-3 text-sm" wire:click="askToToggle({{ $account->id }})" :aria-label="($account->is_active ? __('settings.switch_off') : __('settings.switch_on')).' '.$account->name">{{ $account->is_active ? __('settings.switch_off') : __('settings.switch_on') }}</x-button>
                </div>
            </li>
        @endforeach
    </ul>
    <x-card :title="$editingId ? __('money.change_account') : __('money.add_account')" class="max-w-2xl">
        <form wire:submit="save" class="flex flex-col gap-4">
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
            <div class="flex gap-3">
                <x-button type="submit">{{ __('common.save') }}</x-button>
                @if ($editingId)
                    <x-button variant="plain" wire:click="stop">{{ __('settings.stop_editing') }}</x-button>
                @endif
            </div>
        </form>
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
