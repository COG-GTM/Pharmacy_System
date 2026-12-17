<?php

return [

    /*
    |--------------------------------------------------------------------------
    | OpenID Connect
    |--------------------------------------------------------------------------
    |
    | The dashboard signs users in through the OIDC provider (authorization
    | code flow) and the client API accepts access tokens issued by it.
    | Tokens are validated against the provider's JWKS and mapped to a local
    | user through the configured e-mail claim.
    |
    */

    'issuer' => env('OIDC_ISSUER'),

    'client_id' => env('OIDC_CLIENT_ID'),

    'client_secret' => env('OIDC_CLIENT_SECRET'),

    // Defaults to the oidc.callback route when empty.
    'redirect_uri' => env('OIDC_REDIRECT_URI'),

    'scopes' => ['openid', 'email', 'profile'],

    'email_claim' => env('OIDC_EMAIL_CLAIM', 'email'),

    // Allowed clock skew in seconds when checking exp / nbf.
    'leeway' => (int) env('OIDC_LEEWAY', 60),

    // Seconds to cache the discovery document and JWKS.
    'cache_ttl' => (int) env('OIDC_CACHE_TTL', 3600),

    'timeout' => (int) env('OIDC_TIMEOUT', 5),

];
