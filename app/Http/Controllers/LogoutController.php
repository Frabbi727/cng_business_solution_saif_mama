<?php

namespace App\Http\Controllers;

use App\Enums\LogAction;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LogoutController extends Controller
{
    public function __invoke(Request $request, ActivityLogger $logger): RedirectResponse
    {
        $logger->record(LogAction::Logout, $request->user(), 'log.auth.logout');

        $locale = $request->user()->locale;

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('locale', $locale);

        return redirect()->route('login');
    }
}
