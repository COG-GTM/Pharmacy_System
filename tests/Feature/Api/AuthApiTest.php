<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\DatabaseTestCase;

class AuthApiTest extends DatabaseTestCase
{
    public function test_register_creates_client_account()
    {
        Event::fake([Registered::class]);

        $this->postJson('/api/register', [
            'name' => 'Nour',
            'email' => 'nour@example.test',
            'password' => 'secret1',
            'password_confirmation' => 'secret1',
            'id' => '29001016666666',
            'gender' => 'Female',
            'date_of_birth' => '1999-09-09',
            'phone' => '01212345678',
        ])->assertOk()
            ->assertJsonPath('message', 'Client added successfully')
            ->assertJsonPath('data.name', 'Nour')
            ->assertJsonPath('data.phone', '01212345678');

        $this->assertTrue(User::where('email', 'nour@example.test')->firstOrFail()->hasRole('client'));
        Event::assertDispatched(Registered::class);
    }

    public function test_register_validates_payload()
    {
        $this->postJson('/api/register', ['email' => 'not-an-email', 'password' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password', 'id', 'gender', 'phone']);
    }

    public function test_login_issues_token_only_for_clients_with_valid_password()
    {
        $client = $this->createClient(['email' => 'client@example.test', 'password' => Hash::make('secret1')]);
        $admin = User::factory()->create(['email' => 'admin@example.test', 'password' => Hash::make('secret1')]);
        $admin->assignRole('admin');

        $token = $this->postJson('/api/login', ['email' => 'client@example.test', 'password' => 'secret1', 'device_name' => 'phone'])
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('|', $token);
        $this->assertNotNull($client->user->fresh()->last_login);

        $this->postJson('/api/login', ['email' => 'client@example.test', 'password' => 'wrong', 'device_name' => 'phone'])
            ->assertJsonValidationErrors('email');
        $this->postJson('/api/login', ['email' => 'admin@example.test', 'password' => 'secret1', 'device_name' => 'phone'])
            ->assertJsonValidationErrors('email');
    }

    public function test_resend_verification_only_for_unverified_clients()
    {
        Notification::fake();
        $verified = $this->createClient();
        $unverified = $this->createClient(['email_verified_at' => null]);

        $this->getJson("/api/email/resend/{$verified->id}")->assertStatus(422);
        $this->getJson("/api/email/resend/{$unverified->id}")->assertOk()->assertSee('The email verification has been resubmitted');

        Notification::assertSentTo($unverified->user, VerifyEmail::class);
        Notification::assertNotSentTo($verified->user, VerifyEmail::class);
    }
}
