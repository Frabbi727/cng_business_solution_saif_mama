<form wire:submit="login">
    @if (session('status'))
        <p role="status">{{ session('status') }}</p>
    @endif
    <label for="phone">{{ __('auth.phone_label') }}</label>
    <input id="phone" type="tel" wire:model="phone" autocomplete="username" autofocus>
    @error('phone') <p role="alert">{{ $message }}</p> @enderror
    <label for="password">{{ __('auth.password_label') }}</label>
    <input id="password" type="password" wire:model="password" autocomplete="current-password">
    @error('password') <p role="alert">{{ $message }}</p> @enderror
    <label><input type="checkbox" wire:model="remember"> {{ __('auth.remember') }}</label>
    <button type="submit">{{ __('auth.login') }}</button>
</form>
