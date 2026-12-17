<?php

namespace App\Http\Middleware;

use App\Auth\OidcIdentity;
use App\Jobs\WelcomeEmailJob;
use App\Models\User;
use App\Services\Oidc\OidcClient;
use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthenticateWithOidc implements AuthenticatesRequests
{
    public const SESSION_ID_TOKEN = 'oidc.id_token';

    /**
     * Authenticate the request from an OIDC token: the bearer access token for
     * API clients, or the ID token obtained at sign-in for dashboard sessions.
     * Every request re-validates the token signature and claims.
     */
    public function handle(Request $request, Closure $next)
    {
        // Bearer tokens are only accepted on the API; the dashboard only trusts its session.
        $bearer = $request->is('api/*') ? $request->bearerToken() : null;
        $token = $bearer ?? ($request->hasSession() ? $request->session()->get(self::SESSION_ID_TOKEN) : null);
        $claims = is_string($token) ? app(OidcClient::class)->validateToken($token) : null;

        // ID tokens (which carry the sign-in nonce) are only accepted from the dashboard session.
        if ($bearer && isset($claims->nonce)) {
            $claims = null;
        }

        $user = $claims ? OidcIdentity::resolve($claims) : null;

        if (! $user) {
            if ($request->hasSession()) {
                $request->session()->forget(self::SESSION_ID_TOKEN);
            }

            if ($bearer || $request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Unauthenticated.', 'error' => 'invalid_token'], 401, [
                    'WWW-Authenticate' => 'Bearer error="invalid_token"',
                ]);
            }

            return redirect()->guest(route('oidc.login'));
        }

        $request->attributes->set(OidcIdentity::CLAIMS, $claims);
        $request->attributes->set(OidcIdentity::USER, $user);

        if (! $user->last_login || Carbon::parse($user->last_login)->lt(now()->subDay())) {
            User::whereKey($user->id)->update(['last_login' => now()]);
        }

        // The provider verified the address (see OidcIdentity::resolve).
        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            WelcomeEmailJob::dispatchAfterResponse($user);
        }

        // Role, ban and e-mail verification middleware read the request user.
        Auth::setUser($user);

        return $next($request);
    }
}
