<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $production = $this->app->isProduction();

        // Generate https:// links whenever the site is configured for https.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Block migrate:fresh, db:wipe and similar commands on the live database.
        DB::prohibitDestructiveCommands($production);

        // Catch typos in attribute names during development instead of silently dropping data.
        Model::preventSilentlyDiscardingAttributes(! $production);

        Password::defaults(fn () => $production
            ? Password::min(10)->letters()->numbers()
            : Password::min(8));

        // Hard cap on login requests from one IP address. AuthController also
        // limits failed attempts per email with a friendlier message.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(20)->by('ip:'.$request->ip()));

        // Desktop timer API: generous enough for sync bursts, keyed by token.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)
            ->by('token:'.($request->attributes->get('api_token')?->id ?? $request->ip())));
    }
}
