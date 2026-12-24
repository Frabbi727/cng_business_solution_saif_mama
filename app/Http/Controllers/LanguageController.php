<?php

namespace App\Http\Controllers;

use App\Enums\LogAction;
use App\Http\Middleware\SetLocale;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LanguageController extends Controller
{
    public function __invoke(Request $request, ActivityLogger $logger): RedirectResponse
    {
        $locale = $request->validate(['locale' => ['required', Rule::in(array_keys(SetLocale::LOCALES))]])['locale'];
        $user = $request->user();

        $request->session()->put('locale', $locale);

        if ($user !== null && $user->locale !== $locale) {
            DB::transaction(function () use ($user, $locale, $logger): void {
                $old = $user->locale;
                $user->update(['locale' => $locale]);
                $logger->record(LogAction::Updated, $user, 'log.user.language', [], ['locale' => $old], ['locale' => $locale]);
            });
        }

        return back(fallback: route('home'));
    }
}
