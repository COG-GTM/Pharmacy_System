<?php

namespace App\Services\Oidc;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;
use Jumbojett\OpenIDConnectClient;
use Jumbojett\OpenIDConnectClientException;

class OidcClient extends OpenIDConnectClient
{
    public const ALLOWED_ALGORITHMS = ['RS256', 'RS384', 'RS512', 'PS256', 'PS512'];

    protected int $tokenLeeway;

    protected bool $refreshing = false;

    public function __construct()
    {
        parent::__construct(config('oidc.issuer'), config('oidc.client_id'), config('oidc.client_secret'));

        $this->setRedirectURL(config('oidc.redirect_uri') ?: route('oidc.callback'));
        $this->addScope(config('oidc.scopes', ['openid', 'email']));
        $this->setTimeout((int) config('oidc.timeout', 5));
        $this->tokenLeeway = (int) config('oidc.leeway', 60);
    }

    /**
     * Validate an ID or access token issued by the provider and return its claims.
     *
     * The signature is checked against the provider's JWKS (symmetric and
     * unsigned tokens are rejected), then iss, aud, sub, exp and nbf.
     */
    public function validateToken(string $jwt): ?object
    {
        try {
            $header = $this->decodeJWT($jwt, 0);

            if (! is_object($header) || ! in_array($header->alg ?? null, static::ALLOWED_ALGORITHMS, true) || ! $this->verifyJWTSignature($jwt)) {
                return null;
            }
        } catch (OpenIDConnectClientException $e) {
            return null;
        }

        $claims = $this->decodeJWT($jwt, 1);

        if (! is_object($claims) || empty($claims->sub)) {
            return null;
        }

        $now = time();

        $valid_issuer = rtrim((string) ($claims->iss ?? ''), '/') === rtrim($this->getIssuer(), '/');
        $valid_audience = in_array($this->getClientID(), (array) ($claims->aud ?? []), true);
        $not_expired = isset($claims->exp) && is_numeric($claims->exp) && $claims->exp >= $now - $this->tokenLeeway;
        $active = ! isset($claims->nbf) || $claims->nbf <= $now + $this->tokenLeeway;

        return ($valid_issuer && $valid_audience && $not_expired && $active) ? $claims : null;
    }

    /**
     * Verify the signature, refetching the JWKS (at most once a minute) when the
     * token is signed with a key the cached set does not contain yet.
     */
    public function verifyJWTSignature(string $jwt): bool
    {
        try {
            return parent::verifyJWTSignature($jwt);
        } catch (OpenIDConnectClientException $e) {
            if (! Cache::add('oidc.jwks_refreshed', true, 60)) {
                throw $e;
            }

            // Refetch bypassing the cache; the cached set is only replaced on success.
            $this->refreshing = true;

            try {
                return parent::verifyJWTSignature($jwt);
            } finally {
                $this->refreshing = false;
            }
        }
    }

    /**
     * Hand provider redirects to Laravel so the session (state, nonce) is saved.
     */
    public function redirect(string $url)
    {
        throw new HttpResponseException(redirect()->away($url));
    }

    /**
     * Cache discovery and JWKS documents so each request does not hit the provider.
     */
    protected function fetchURL(string $url, string $post_body = null, array $headers = [])
    {
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new OpenIDConnectClientException('OIDC provider URLs must use https: ' . $url);
        }

        if ($post_body !== null) {
            return parent::fetchURL($url, $post_body, $headers);
        }

        $key = 'oidc.' . sha1($url);

        if (! $this->refreshing && $cached = Cache::get($key)) {
            return $cached;
        }

        $response = parent::fetchURL($url, $post_body, $headers);

        if (is_string($response) && $this->getResponseCode() === 200 && json_decode($response) !== null) {
            Cache::put($key, $response, (int) config('oidc.cache_ttl', 3600));
        }

        return $response;
    }

    protected function startSession()
    {
        // State and nonce live in the Laravel session, see getSessionKey().
    }

    protected function commitSession()
    {
        // Laravel's StartSession middleware persists the session.
    }

    protected function getSessionKey(string $key)
    {
        return session()->get('oidc_flow.' . $key, false);
    }

    protected function setSessionKey(string $key, $value)
    {
        session()->put('oidc_flow.' . $key, $value);
    }

    protected function unsetSessionKey(string $key)
    {
        session()->forget('oidc_flow.' . $key);
    }
}
