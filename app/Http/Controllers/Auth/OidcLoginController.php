<?php

namespace App\Http\Controllers\Auth;

use App\Auth\OidcIdentity;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateWithOidc;
use App\Providers\RouteServiceProvider;
use App\Services\Oidc\OidcClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Jumbojett\OpenIDConnectClientException;

class OidcLoginController extends Controller
{
    /**
     * Start the authorization code flow, or finish it on the provider callback.
     */
    public function __invoke(Request $request, OidcClient $client)
    {
        if ($request->has('code') && ! hash_equals((string) $request->session()->get('oidc_flow.openid_connect_state'), (string) $request->query('state'))) {
            abort(401, 'OIDC sign-in failed.');
        }

        try {
            $client->authenticate();
        } catch (OpenIDConnectClientException|\TypeError $e) {
            abort(401, 'OIDC sign-in failed.');
        }

        $id_token = $client->getIdToken();
        $claims = $client->validateToken($id_token);

        if (! $claims || ! OidcIdentity::resolve($claims)) {
            abort(403, 'No account is linked to this identity.');
        }

        // Drop any legacy guard login (without rotating its remember token) so
        // AuthenticateSession does not keep or compare a previous user's password hash.
        $request->session()->forget(Auth::guard()->getName());
        Auth::guard()->forgetUser();
        $request->session()->regenerate();
        $request->session()->forget('password_hash_' . Auth::getDefaultDriver());
        $request->session()->put(AuthenticateWithOidc::SESSION_ID_TOKEN, $id_token);

        return redirect()->intended(RouteServiceProvider::HOME);
    }
}
