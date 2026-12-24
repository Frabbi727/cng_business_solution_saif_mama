<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public const LOCALES = ['bn' => 'বাংলা', 'en' => 'English'];

    /**
     * Use the language the user saved, or the one picked on the login page.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale($request->user()?->locale ?? $request->session()->get('locale', config('app.locale')));

        return $next($request);
    }
}
