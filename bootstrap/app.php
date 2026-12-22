<?php

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Env;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Keep .env values per request ($_ENV / $_SERVER) instead of the process-wide environment.
// Thread-safe PHP under Apache on Windows shares one environment between parallel requests,
// so one request finishing could wipe APP_KEY for another ("No application encryption key").
Env::disablePutenv();

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
        $middleware->append(SecurityHeaders::class);
        $middleware->alias(['auth.token' => AuthenticateApiToken::class]);
        // Proxy headers are trusted from config/trustedproxy.php (TRUSTED_PROXIES). This callback
        // runs before .env is loaded, so env() here would never see that value.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // An expired session should not show a bare "419 Page Expired" screen.
        // Send the user back to the form with their input and a clear message.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419 || ! $e->getPrevious() instanceof TokenMismatchException || $request->expectsJson()) {
                return null;
            }
            $target = $request->routeIs('logout') || ! $request->user() ? route('login') : url()->previous();

            return redirect($target)
                ->withInput($request->except(['password', 'password_confirmation', 'current_password', '_token']))
                ->with('error', 'Your session expired. Please try again.');
        });
    })->create();
