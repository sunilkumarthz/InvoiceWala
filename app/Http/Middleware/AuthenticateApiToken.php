<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs in API requests from the desktop timer with an "Authorization: Bearer <token>" header.
 * Tokens are created and revoked on the Account page.
 */
class AuthenticateApiToken
{
    /** Wrong tokens allowed from one IP address per minute before it has to wait. */
    public const MAX_FAILURES = 10;

    public function handle(Request $request, Closure $next): Response
    {
        // The "api" rate limit runs after sign-in, so wrong tokens are limited here, per IP address.
        $failures = 'api-token-failures:'.$request->ip();
        if (RateLimiter::tooManyAttempts($failures, self::MAX_FAILURES)) {
            return response()->json(['message' => 'Too many requests with a wrong API token. Try again in a minute.'], 429, [
                'Retry-After' => RateLimiter::availableIn($failures),
            ]);
        }

        $plain = $request->bearerToken();
        $token = $plain ? ApiToken::findByPlainText($plain) : null;

        if (! $token || ! $token->user) {
            RateLimiter::hit($failures, 60);

            return response()->json(['message' => 'The API token is missing, wrong or revoked. Create a new one on the Account page.'], 401);
        }

        // Record use at most once a minute so every sync call does not write to the database.
        if (! $token->last_used_at || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now(), 'last_used_ip' => $request->ip()])->saveQuietly();
        }

        $request->attributes->set('api_token', $token);
        $request->setUserResolver(fn () => $token->user);

        return $next($request);
    }
}
