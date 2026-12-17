<?php

namespace App\Http\Middleware;

use App\Auth\OidcIdentity;
use App\Services\Oidc\OidcClient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthenticateWithOidc
{
    public const SESSION_ID_TOKEN = 'oidc.id_token';

    /**
     * Authenticate the request from an OIDC token: the bearer access token for
     * API clients, or the ID token obtained at sign-in for dashboard sessions.
     * Every request re-validates the token signature and claims.
     */
    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken() ?? ($request->hasSession() ? $request->session()->get(self::SESSION_ID_TOKEN) : null);
        $claims = is_string($token) ? app(OidcClient::class)->validateToken($token) : null;
        $user = $claims ? OidcIdentity::resolve($claims) : null;

        if (! $user) {
            if ($request->hasSession()) {
                $request->session()->forget(self::SESSION_ID_TOKEN);
            }

            if ($request->bearerToken() || $request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.', 'error' => 'invalid_token'], 401, [
                    'WWW-Authenticate' => 'Bearer error="invalid_token"',
                ]);
            }

            return redirect()->guest(route('oidc.login'));
        }

        $request->attributes->set(OidcIdentity::CLAIMS, $claims);
        $request->attributes->set(OidcIdentity::USER, $user);

        // Role, ban and e-mail verification middleware read the request user.
        Auth::setUser($user);

        return $next($request);
    }
}
