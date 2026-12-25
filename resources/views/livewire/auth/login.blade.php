<form wire:submit="login" class="flex flex-col gap-4">
    <h1 class="text-2xl font-semibold">{{ __('auth.login') }}</h1>
    @if (session('status'))
        <p role="status" class="rounded-lg bg-page px-4 py-3">{{ session('status') }}</p>
    @endif
    <x-field name="phone" type="tel" :label="__('auth.phone_label')" autocomplete="username" autofocus />
    <x-field name="password" type="password" :label="__('auth.password_label')" autocomplete="current-password" />
    <label class="flex min-h-control items-center gap-3"><input type="checkbox" wire:model="remember" class="size-5 accent-brand"> {{ __('auth.remember') }}</label>
    <x-button type="submit">{{ __('auth.login') }}</x-button>
</form>
