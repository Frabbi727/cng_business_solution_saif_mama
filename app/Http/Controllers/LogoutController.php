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

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
