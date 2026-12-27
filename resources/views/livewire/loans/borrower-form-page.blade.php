<div>
    <x-form-page :$back>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="form.name" :label="__('settings.name')" maxlength="80" autocomplete="off" />
            <x-field name="form.phone" type="tel" :label="__('people.phone')" maxlength="20" autocomplete="off" />
        </div>
        <x-field name="form.note" :label="__('money.note')" maxlength="300" />
    </x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
