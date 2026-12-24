<?php

namespace App\Livewire\Auth;

use App\Enums\LogAction;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\PhoneNumber;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.guest')]
class Login extends Component
{
    private const MAX_TRIES = 5;

    private const LOCK_SECONDS = 60;

    public string $phone = '';

    public string $password = '';

    public bool $remember = false;

    public function login(ActivityLogger $logger): void
    {
        $this->validate(['phone' => ['required', 'string', 'max:30'], 'password' => ['required', 'string', 'max:200']]);

        $phone = PhoneNumber::normalize($this->phone);

        if (! PhoneNumber::isValid($phone)) {
            throw ValidationException::withMessages(['phone' => __('auth.phone')]);
        }

        $throttleKey = 'login|'.$phone.'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_TRIES)) {
            throw ValidationException::withMessages([
                'phone' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($throttleKey)]),
            ]);
        }

        $isActive = fn (User $user): bool => $user->is_active;

        if (! Auth::attemptWhen(['phone' => $phone, 'password' => $this->password], $isActive, $this->remember)) {
            RateLimiter::hit($throttleKey, self::LOCK_SECONDS);
            $logger->record(LogAction::LoginFailed, null, 'log.auth.login_failed', ['phone' => $phone]);
            $this->reset('password');

            throw ValidationException::withMessages(['phone' => __('auth.failed')]);
        }

        RateLimiter::clear($throttleKey);
        Session::regenerate();
        $logger->record(LogAction::Login, Auth::user(), 'log.auth.login');

        $this->redirectIntended(route('home'));
    }

    public function render(): View
    {
        return view('livewire.auth.login')->title(__('auth.login'));
    }
}
