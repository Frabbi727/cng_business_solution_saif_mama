<div>
    <x-form-page :back="route('settings.users')">
        @error('user') <p role="alert" class="rounded-lg bg-act-pay/10 px-4 py-3 font-medium text-act-pay">{{ $message }}</p> @enderror
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="form.name" :label="__('settings.name')" maxlength="80" autocomplete="off" />
            <x-field name="form.phone" type="tel" :label="__('auth.phone_label')" autocomplete="off" />
            <x-field name="form.role" :label="__('settings.role')" :options="$roles" :hint="__('settings.role_hint')" />
            @unless ($userId)<x-field name="form.password" type="password" :label="__('auth.password_label')" :hint="__('settings.password_hint')" autocomplete="new-password" />@endunless
        </div>
    </x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
