<?php

namespace Tests\Feature\Console;

use App\Models\User;
use App\Notifications\InactiveUserNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\DatabaseTestCase;

class CommandsTest extends DatabaseTestCase
{
    public function test_create_admin_creates_user_with_admin_role()
    {
        $this->artisan('create:admin', ['--email' => 'new-admin@example.test', '--password' => 'secret-pass'])
            ->expectsOutput('Admin user created successfully.')
            ->assertExitCode(0);

        $admin = User::where('email', 'new-admin@example.test')->firstOrFail();
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertTrue(Hash::check('secret-pass', $admin->password));
    }

    public function test_create_admin_refuses_existing_email()
    {
        User::factory()->create(['email' => 'taken@example.test']);

        $this->artisan('create:admin', ['--email' => 'taken@example.test', '--password' => 'secret-pass'])
            ->expectsOutput('A user with this email already exists.')
            ->assertExitCode(1);
    }

    public function test_inactive_users_notification_only_targets_users_inactive_for_a_month()
    {
        Notification::fake();
        $inactive = User::factory()->create(['name' => 'Omar']);
        $active = User::factory()->create();
        User::whereKey($inactive->id)->update(['last_login' => now()->subMonths(2)]);
        User::whereKey($active->id)->update(['last_login' => now()->subDay()]);

        $this->artisan('send:inactive-users-notification')->assertExitCode(0);

        Notification::assertSentTo($inactive, InactiveUserNotification::class, function ($notification) use ($inactive) {
            $mail = $notification->toMail($inactive);

            return $notification->via($inactive) === ['mail']
                && $mail->subject === 'Our website misses you'
                && $mail->greeting === 'Our Dear user Omar We miss you!'
                && $notification->toArray($inactive) === [];
        });
        Notification::assertNotSentTo($active, InactiveUserNotification::class);
    }
}
