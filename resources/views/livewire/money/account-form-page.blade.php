<div>
    <x-form-page :back="route('money.accounts')">
        <div class="grid gap-4 sm:grid-cols-2">
            @unless ($accountId)<x-field name="form.type" :label="__('money.account_type')" :options="$types" wire:model.live="form.type" />@endunless
            <x-field name="form.name" :label="__('settings.name')" :hint="__('money.account_name_hint')" maxlength="80" autocomplete="off" />
            @if ($form['type'] === 'bank')
                <x-field name="form.bank_name" :label="__('money.bank_name')" maxlength="80" autocomplete="off" />
                <x-field name="form.branch" :label="__('money.branch')" maxlength="80" autocomplete="off" />
            @endif
            @if ($form['type'] !== 'cash')<x-field name="form.account_number" :label="__('money.account_number')" maxlength="40" autocomplete="off" />@endif
        </div>
    </x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
