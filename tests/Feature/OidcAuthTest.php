<?php

namespace Tests\Feature;

use App\Auth\OidcIdentity;
use App\Models\User;
use App\Services\Oidc\OidcClient;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\AuthenticationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Tests\Traits\OidcTokens;

class OidcAuthTest extends TestCase
{
    use OidcTokens;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // The full migration set does not run on a fresh database, so load only the tables these routes touch.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        $this->artisan('migrate', ['--path' => [
            'database/migrations/2014_10_12_000000_create_users_table.php',
            'database/migrations/2017_03_04_000000_create_bans_table.php',
            'database/migrations/2019_12_14_000001_create_personal_access_tokens_table.php',
            'database/migrations/2023_03_27_211933_create_orders_table.php',
            'database/migrations/2023_03_28_225313_create_permission_tables.php',
            'database/migrations/2023_03_31_202823_add_doctor_id_to_orders_table.php',
            'database/migrations/2023_04_03_180722_add_email_verified_at_to_users_table.php',
            'database/migrations/2023_04_03_183424_add_delivering_adress_to_orders_table.php',
            'database/migrations/2023_04_04_151455_add_last_login_to_users_table.php',
            'database/migrations/2023_04_04_233733_add_banned_at_to_users_table.php',
        ]])->assertSuccessful();

        $this->seed(RoleSeeder::class);

        User::factory()->create(['email' => 'client@example.test'])->assignRole('client');
        User::factory()->create(['email' => 'admin@example.test'])->assignRole('admin');
    }

    public function test_api_resolves_identity_from_access_token_claims()
    {
        $this->withToken($this->oidcToken())
            ->getJson('/api/orders')
            ->assertOk()
            ->assertJson(['data' => []]);
    }

    public function test_api_user_profile_omits_role_metadata()
    {
        $this->withToken($this->oidcToken())
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', 'client@example.test')
            ->assertJsonMissingPath('roles');
    }

    public function test_api_rejects_missing_token()
    {
        $this->getJson('/api/orders')->assertUnauthorized();
        $this->get('/api/orders')->assertUnauthorized();
    }

    public function test_api_rejects_legacy_sanctum_token()
    {
        $token = User::where('email', 'client@example.test')->first()->createToken('legacy')->plainTextToken;

        $this->withToken($token)->getJson('/api/orders')->assertUnauthorized();
    }

    public function test_api_rejects_basic_auth()
    {
        $this->withHeaders(['Authorization' => 'Basic ' . base64_encode('client@example.test:password')])
            ->getJson('/api/orders')
            ->assertUnauthorized();
    }

    #[DataProvider('invalidClaims')]
    public function test_api_rejects_invalid_claims(array $claims)
    {
        $this->withToken($this->oidcToken($claims))
            ->getJson('/api/orders')
            ->assertUnauthorized()
            ->assertJson(['error' => 'invalid_token']);
    }

    public static function invalidClaims(): array
    {
        return [
            'expired' => [['exp' => time() - 3600]],
            'not yet valid' => [['nbf' => time() + 3600]],
            'other audience' => [['aud' => 'another-client']],
            'other issuer' => [['iss' => 'https://evil.example.test']],
            'missing subject' => [['sub' => null]],
            'unverified email' => [['email_verified' => false]],
            'unknown user' => [['email' => 'nobody@example.test']],
        ];
    }

    public function test_api_rejects_tampered_token()
    {
        [$header, , $signature] = explode('.', $this->oidcToken());
        $payload = $this->base64UrlEncode(json_encode([
            'iss' => $this->oidcIssuer,
            'aud' => 'pharmacy-system',
            'sub' => 'test-user',
            'email' => 'admin@example.test',
            'email_verified' => true,
            'exp' => time() + 300,
        ]));

        $this->withToken($header . '.' . $payload . '.' . $signature)
            ->getJson('/api/orders')
            ->assertUnauthorized();
    }

    public function test_api_rejects_symmetrically_signed_token()
    {
        [, $payload] = explode('.', $this->oidcToken());
        $header = $this->base64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $signature = $this->base64UrlEncode(hash_hmac('sha256', $header . '.' . $payload, 'test-only-secret', true));

        $this->withToken($header . '.' . $payload . '.' . $signature)
            ->getJson('/api/orders')
            ->assertUnauthorized();
    }

    public function test_api_is_limited_to_clients()
    {
        $this->withToken($this->oidcToken(['email' => 'admin@example.test']))
            ->getJson('/api/orders')
            ->assertForbidden();
    }

    public function test_api_rejects_id_token_as_bearer()
    {
        $this->withToken($this->oidcToken(['nonce' => 'abc']))
            ->getJson('/api/orders')
            ->assertUnauthorized();
    }

    public function test_banned_user_is_rejected()
    {
        User::where('email', 'client@example.test')->update(['banned_at' => now()]);

        $this->withToken($this->oidcToken())
            ->getJson('/api/orders')
            ->assertUnauthorized();
    }

    public function test_request_records_last_login()
    {
        $this->withToken($this->oidcToken())->getJson('/api/orders')->assertOk();

        $this->assertNotNull(User::where('email', 'client@example.test')->value('last_login'));
    }

    public function test_dashboard_redirects_to_oidc_login_without_session_token()
    {
        $this->get('/revenue')->assertRedirect(route('oidc.login'));
    }

    public function test_dashboard_rejects_bearer_token()
    {
        $this->withToken($this->oidcToken(['email' => 'admin@example.test']))
            ->get('/revenue')
            ->assertRedirect(route('oidc.login'));
    }

    public function test_dashboard_ignores_legacy_session_login()
    {
        $this->actingAs(User::where('email', 'admin@example.test')->first())
            ->get('/revenue')
            ->assertRedirect(route('oidc.login'));
    }

    public function test_dashboard_resolves_identity_from_session_id_token()
    {
        $this->withSession(['oidc' => ['id_token' => $this->oidcToken(['email' => 'admin@example.test'])]])
            ->getJson('/status/statusbarchart')
            ->assertOk()
            ->assertJson(['labels' => ['New', 'Processing', 'WaitingForUserConfirmation', 'Canceled', 'Delivered']]);
    }

    public function test_home_accepts_oidc_session()
    {
        $this->withSession(['oidc' => ['id_token' => $this->oidcToken(['email' => 'admin@example.test'])]])
            ->get('/home')
            ->assertOk();
    }

    public function test_dashboard_drops_expired_session_id_token()
    {
        $this->withSession(['oidc' => ['id_token' => $this->oidcToken(['email' => 'admin@example.test', 'exp' => time() - 3600])]])
            ->get('/revenue')
            ->assertRedirect(route('oidc.login'))
            ->assertSessionMissing('oidc.id_token');
    }

    public function test_role_middleware_uses_oidc_identity()
    {
        $this->withSession(['oidc' => ['id_token' => $this->oidcToken()]])
            ->get('/revenue')
            ->assertForbidden();
    }

    public function test_login_redirects_to_provider_with_state()
    {
        $this->fakeOidcProvider();

        $response = $this->get(route('oidc.login'));

        $response->assertRedirect();
        $this->assertStringStartsWith($this->oidcIssuer . '/protocol/openid-connect/auth?', $response->headers->get('Location'));
        $this->assertStringContainsString('client_id=pharmacy-system', $response->headers->get('Location'));
        $response->assertSessionHas('oidc_flow.openid_connect_state');
        $response->assertSessionHas('oidc_flow.openid_connect_nonce');
    }

    public function test_callback_stores_validated_id_token_in_session()
    {
        $this->fakeOidcProvider();
        $id_token = $this->oidcToken(['email' => 'admin@example.test', 'nonce' => 'n']);
        $client = app(OidcClient::class);

        $this->app->instance(OidcClient::class, new class($client, $id_token) extends OidcClient {
            public function __construct(private OidcClient $inner, private string $token)
            {
            }

            public function authenticate(): bool
            {
                return true;
            }

            public function getIdToken()
            {
                return $this->token;
            }

            public function validateToken(string $jwt): ?object
            {
                return $this->inner->validateToken($jwt);
            }
        });

        $this->get(route('oidc.callback'))
            ->assertRedirect('/home')
            ->assertSessionHas('oidc.id_token', $id_token);
    }

    public function test_callback_rejects_mismatched_state()
    {
        $this->fakeOidcProvider();

        $this->withSession(['oidc_flow' => ['openid_connect_state' => 'expected']])
            ->get(route('oidc.callback', ['code' => 'abc', 'state' => 'forged']))
            ->assertUnauthorized();
    }

    public function test_api_rejects_email_differing_in_case()
    {
        $this->withToken($this->oidcToken(['email' => 'CLIENT@example.test']))
            ->getJson('/api/orders')
            ->assertUnauthorized();
    }

    public function test_identity_is_unavailable_outside_oidc_routes()
    {
        $this->expectException(AuthenticationException::class);

        OidcIdentity::user();
    }
}
