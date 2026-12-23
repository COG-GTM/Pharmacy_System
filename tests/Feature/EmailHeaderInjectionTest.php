<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

/**
 * CVE-2026-48019 / GHSA-5vg9-5847-vvmq: the default "email" rule accepted CR/LF in the local part.
 */
class EmailHeaderInjectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // The full migration set does not run on a fresh database, so load only the tables registration touches.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        $this->artisan('migrate', ['--path' => [
            'database/migrations/2014_10_12_000000_create_users_table.php',
            'database/migrations/2023_04_03_180722_add_email_verified_at_to_users_table.php',
            'database/migrations/2023_04_04_233733_add_banned_at_to_users_table.php',
        ]])->assertSuccessful();
    }

    public function test_registration_rejects_line_breaks_in_email()
    {
        foreach ([
            "\"a\r\n Bcc: victim\"@example.test",
            "a\r\n @example.test",
        ] as $email) {
            $this->register($email)->assertSessionHasErrors('email');
        }

        $this->assertSame(0, User::count());
    }

    public function test_registration_accepts_a_plain_email()
    {
        $this->register('client@example.test')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'client@example.test']);
    }

    private function register(string $email)
    {
        return $this->from('/register')->post('/register', [
            'name' => 'Client',
            'email' => $email,
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
        ]);
    }
}
