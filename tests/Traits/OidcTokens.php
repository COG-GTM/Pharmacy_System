<?php

namespace Tests\Traits;

use App\Services\Oidc\OidcClient;

trait OidcTokens
{
    protected static $oidcKey;

    protected string $oidcIssuer = 'https://idp.example.test/realms/pharmacy';

    /**
     * Configure a fake OIDC provider and return an RS256 token signed by it.
     */
    protected function oidcToken(array $claims = [], array $header = []): string
    {
        $this->fakeOidcProvider();

        $header = array_merge(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'test-key'], $header);

        $claims = array_merge([
            'iss' => $this->oidcIssuer,
            'aud' => 'pharmacy-system',
            'sub' => 'test-user',
            'email' => 'client@example.test',
            'email_verified' => true,
            'iat' => time(),
            'exp' => time() + 300,
        ], $claims);

        $input = $this->base64UrlEncode(json_encode($header)) . '.' . $this->base64UrlEncode(json_encode($claims));

        openssl_sign($input, $signature, static::$oidcKey, OPENSSL_ALGO_SHA256);

        return $input . '.' . $this->base64UrlEncode($signature);
    }

    protected function fakeOidcProvider(): void
    {
        config([
            'oidc.issuer' => $this->oidcIssuer,
            'oidc.client_id' => 'pharmacy-system',
            'oidc.client_secret' => 'test-only-secret',
        ]);

        static::$oidcKey ??= openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);

        $rsa = openssl_pkey_get_details(static::$oidcKey)['rsa'];

        $documents = [
            $this->oidcIssuer . '/.well-known/openid-configuration' => json_encode([
                'issuer' => $this->oidcIssuer,
                'authorization_endpoint' => $this->oidcIssuer . '/protocol/openid-connect/auth',
                'token_endpoint' => $this->oidcIssuer . '/protocol/openid-connect/token',
                'jwks_uri' => $this->oidcIssuer . '/protocol/openid-connect/certs',
            ]),
            $this->oidcIssuer . '/protocol/openid-connect/certs' => json_encode([
                'keys' => [[
                    'kty' => 'RSA',
                    'kid' => 'test-key',
                    'use' => 'sig',
                    'alg' => 'RS256',
                    'n' => $this->base64UrlEncode($rsa['n']),
                    'e' => $this->base64UrlEncode($rsa['e']),
                ]],
            ]),
        ];

        $this->app->bind(OidcClient::class, fn () => new class($documents) extends OidcClient {
            public function __construct(private array $documents)
            {
                parent::__construct();
            }

            protected function fetchURL(string $url, string $post_body = null, array $headers = [])
            {
                return $this->documents[$url] ?? false;
            }
        });
    }

    protected function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
