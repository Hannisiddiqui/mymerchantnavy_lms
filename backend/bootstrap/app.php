<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind Nginx / a CDN the app must trust the proxy's headers, or HTTPS links and client IPs come out wrong.
        $middleware->trustProxies(at: env('TRUSTED_PROXIES', '*'));
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->redirectGuestsTo(function ($request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return null;
            }
            return route('login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Every server error also lands in Admin > Bug Catcher.
        $exceptions->report(function (\Throwable $e) {
            try {
                \App\Models\ErrorReport::capture('lms-server', class_basename($e).': '.$e->getMessage(),
                    app()->runningInConsole() ? null : request()->url(), $e->getFile().':'.$e->getLine());
            } catch (\Throwable) {
                // the database itself may be what broke
            }
        });
    })->create();
