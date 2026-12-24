<?php

use App\Enums\LogAction;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\SetLocale;
use App\Services\ActivityLogger;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SetLocale::class, EnsureActiveUser::class]);
        $middleware->redirectUsersTo('/home');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Runs after the failed action's transaction has been rolled back, so the row is kept.
        $exceptions->render(function (HttpException $exception, Request $request): void {
            if ($exception->getStatusCode() === 403 && $request->user() !== null) {
                app(ActivityLogger::class)->record(
                    LogAction::AccessRefused,
                    null,
                    'log.auth.access_refused',
                    ['path' => $request->path()],
                );
            }
        });
    })->create();
