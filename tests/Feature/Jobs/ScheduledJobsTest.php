<?php

namespace Tests\Feature\Jobs;

use App\Jobs\AssignNewOrder;
use App\Jobs\ChangeOrderStatusJob;
use App\Jobs\OrderConfirmationJob;
use App\Jobs\WelcomeEmailJob;
use App\Mail\OrderConfirmation;
use App\Notifications\OrderConfirmationNotification;
use App\Notifications\WelcomeEmailNotification;
use Illuminate\Support\Facades\Notification;
use Tests\DatabaseTestCase;

class ScheduledJobsTest extends DatabaseTestCase
{
    public function test_assign_new_order_routes_new_orders_to_highest_priority_pharmacy_in_delivery_area()
    {
        $area = $this->createArea();
        $lowPriority = $this->createPharmacy(['area_id' => $area->id, 'priority' => 1]);
        $highPriority = $this->createPharmacy(['area_id' => $area->id, 'priority' => 5]);
        $this->createPharmacy(['area_id' => $this->createArea()->id, 'priority' => 10]);
        $client = $this->createClient();
        $address = $this->createAddress($client, $area);
        $order = $this->createOrder($lowPriority, $client, ['delivering_address_id' => $address->id]);
        $delivered = $this->createOrder($lowPriority, $client, ['status' => 'Delivered', 'delivering_address_id' => $address->id]);

        (new AssignNewOrder)->handle();

        $this->assertSame('Processing', $order->fresh()->status);
        $this->assertEquals($highPriority->id, $order->fresh()->pharmacy_id);
        $this->assertSame('Delivered', $delivered->fresh()->status);
    }

    public function test_change_order_status_marks_confirmed_orders_delivered()
    {
        $pharmacy = $this->createPharmacy();
        $client = $this->createClient();
        $confirmed = $this->createOrder($pharmacy, $client, ['status' => 'Confirmed']);
        $processing = $this->createOrder($pharmacy, $client, ['status' => 'Processing']);

        (new ChangeOrderStatusJob)->handle();

        $this->assertSame('Delivered', $confirmed->fresh()->status);
        $this->assertSame('Processing', $processing->fresh()->status);
    }

    public function test_order_confirmation_job_notifies_client_with_order_mail()
    {
        Notification::fake();
        $client = $this->createClient();
        $order = $this->createOrder($this->createPharmacy(), $client, ['status' => 'WaitingForUserConfirmation']);

        (new OrderConfirmationJob($client->user, $order))->handle();

        Notification::assertSentTo($client->user, OrderConfirmationNotification::class, function ($notification) use ($client) {
            $mail = $notification->toMail($client->user);

            return $notification->via($client->user) === ['mail']
                && $mail instanceof OrderConfirmation
                && $mail->hasTo($client->user->email)
                && $mail->envelope()->subject === 'Order Confirmation'
                && $mail->content()->markdown === 'mails.ConfirmOrder'
                && $mail->attachments() === [];
        });
    }

    public function test_welcome_email_job_greets_user_by_name()
    {
        Notification::fake();
        $user = $this->createClient(['name' => 'Mona'])->user;

        (new WelcomeEmailJob($user))->handle();

        Notification::assertSentTo($user, WelcomeEmailNotification::class, function ($notification) use ($user) {
            $mail = $notification->toMail($user);

            return $mail->subject === 'Welcome to our website'
                && $mail->greeting === 'Hello Mona!'
                && $notification->toArray($user) === [];
        });
    }
}
