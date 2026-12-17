<?php

namespace Tests\Feature\Dashboard;

use App\Jobs\OrderConfirmationJob;
use App\Models\Order;
use App\Models\Prescription;
use Illuminate\Support\Facades\Bus;
use Tests\DatabaseTestCase;

class OrderManagementTest extends DatabaseTestCase
{
    private function orderFixture(): array
    {
        $area = $this->createArea();
        $pharmacy = $this->createPharmacy(['area_id' => $area->id]);
        $doctor = $this->createDoctor($pharmacy);
        $doctor->user->update(['name' => 'Mona Adel']);
        $client = $this->createClient(['name' => 'Karim']);
        $address = $this->createAddress($client, $area);

        return [$pharmacy, $doctor, $client, $address];
    }

    public function test_order_listing_is_scoped_to_the_signed_in_pharmacy_or_doctor()
    {
        [$pharmacy, $doctor, $client, $address] = $this->orderFixture();
        $other = $this->createPharmacy();
        $this->createOrder($pharmacy, $client, ['doctor_id' => $doctor->id, 'is_insured' => 1]);
        $this->createOrder($other, $client, ['status' => 'Delivered']);
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->signIn('admin');
        $this->get('/orders')->assertOk()->assertViewIs('order.index');
        $this->app->forgetInstance('datatables.request');
        $this->getJson('/orders', $ajax)->assertOk()->assertJsonPath('recordsTotal', 2);

        $this->signIn($pharmacy->user);
        $this->app->forgetInstance('datatables.request');
        $this->getJson('/orders', $ajax)->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.name', 'Karim');

        $this->signIn($doctor->user);
        $this->app->forgetInstance('datatables.request');
        $this->getJson('/orders', $ajax)->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.doctor_id', $doctor->user->name);
    }

    public function test_store_prices_order_and_sends_confirmation_when_awaiting_client()
    {
        Bus::fake([OrderConfirmationJob::class]);
        [$pharmacy, $doctor, $client, $address] = $this->orderFixture();
        $medicine = $this->createMedicine(['price' => 1500]);
        $this->signIn($pharmacy->user);

        $this->post('/orders', [
            'user_id' => $client->user_id,
            'pharmacy_id' => $pharmacy->id,
            'doctor_id' => $doctor->id,
            'delivering_address_id' => $address->id,
            'status' => 'WaitingForUserConfirmation',
            'creator_type' => 'pharmacy',
            'is_insured' => 'on',
            'medicine_id' => [$medicine->id],
            'quantity' => ['2'],
        ])->assertRedirect(route('orders.index'))->assertSessionHas('success');

        $order = Order::firstOrFail();
        $this->assertEquals(30, $order->price);
        $this->assertSame(1, (int) $order->is_insured);
        $this->assertSame(2, $order->medicines->first()->pivot->quantity);
        Bus::assertDispatched(OrderConfirmationJob::class);
    }

    public function test_store_rejects_foreign_address_and_doctor_from_another_pharmacy()
    {
        [$pharmacy, $doctor, $client, $address] = $this->orderFixture();
        $strangerAddress = $this->createAddress($this->createClient(), $this->createArea());
        $outsideDoctor = $this->createDoctor($this->createPharmacy());
        $this->signIn('admin');
        $payload = ['user_id' => $client->user_id, 'pharmacy_id' => $pharmacy->id, 'status' => 'New', 'creator_type' => 'pharmacy'];

        $this->post('/orders', $payload + ['delivering_address_id' => $strangerAddress->id])
            ->assertSessionHas('error', "Delivery address doesn't belong to this client!");
        $this->post('/orders', $payload + ['delivering_address_id' => $address->id, 'doctor_id' => $outsideDoctor->id])
            ->assertSessionHas('error', 'The selected doctor does not work in this pharmacy, Please choose the correct doctor!');

        $this->assertSame(0, Order::count());
    }

    public function test_order_details_and_update()
    {
        Bus::fake([OrderConfirmationJob::class]);
        [$pharmacy, $doctor, $client, $address] = $this->orderFixture();
        $order = $this->createOrder($pharmacy, $client, ['delivering_address_id' => $address->id]);
        Prescription::create(['order_id' => $order->id, 'image' => 'image-rx.jpg']);
        $medicine = $this->createMedicine(['price' => 400]);
        $this->signIn('admin');

        $this->getJson("/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('user.id', $client->user_id)
            ->assertJsonPath('address.id', $address->id)
            ->assertJsonPath('prescriptions.0.image', 'image-rx.jpg');

        $this->put("/orders/{$order->id}", [
            'status' => 'Processing',
            'creator_type' => 'pharmacy',
            'doctor_id' => $doctor->id,
            'medicine_id' => [$medicine->id],
            'quantity' => ['3'],
        ])->assertRedirect(route('orders.index'))->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('WaitingForUserConfirmation', $order->status);
        $this->assertEquals(12, $order->price);
        $this->assertEquals($doctor->id, $order->doctor_id);
        Bus::assertDispatched(OrderConfirmationJob::class);
    }

    public function test_destroy_removes_order_with_medicines_and_prescriptions()
    {
        [$pharmacy, , $client] = $this->orderFixture();
        $order = $this->createOrder($pharmacy, $client);
        Order::createOrderMedicine($order, [1], [$this->createMedicine()->id]);
        Prescription::create(['order_id' => $order->id, 'image' => 'image-rx.jpg']);
        $this->signIn('admin');

        $this->delete("/orders/{$order->id}")->assertRedirect(route('orders.index'))->assertSessionHas('success');

        $this->assertNull(Order::find($order->id));
        $this->assertSame(0, Prescription::count());
    }

    public function test_client_cancellation_link_only_cancels_orders_awaiting_confirmation()
    {
        [$pharmacy, , $client] = $this->orderFixture();
        $waiting = $this->createOrder($pharmacy, $client, ['status' => 'WaitingForUserConfirmation']);
        $delivered = $this->createOrder($pharmacy, $client, ['status' => 'Delivered']);
        $this->signIn('admin');

        $this->get("/orders/stauts/{$waiting->id}")->assertOk()->assertViewHas('state', 'WaitingForUserConfirmation')->assertSee('Your order is cancelled successfully!');
        $this->assertSame('Canceled', $waiting->fresh()->status);
        $this->get("/orders/stauts/{$waiting->id}")->assertOk()->assertViewHas('state', 'Canceled');
        $this->get("/orders/stauts/{$delivered->id}")->assertOk()->assertViewHas('state', 'Confirmed');
        $this->assertSame('Delivered', $delivered->fresh()->status);
    }

    public function test_stripe_payment_confirms_waiting_orders_and_reports_other_states()
    {
        [$pharmacy, , $client] = $this->orderFixture();
        $orders = collect(['WaitingForUserConfirmation', 'Canceled', 'Confirmed', 'Delivered'])
            ->mapWithKeys(fn ($status) => [$status => $this->createOrder($pharmacy, $client, ['status' => $status, 'price' => 42])]);
        $this->signIn($client->user);

        $this->get("/stripe/{$orders['WaitingForUserConfirmation']->id}")->assertOk()->assertViewIs('stripe')->assertSee('Pay Now $42');

        $this->post('/stripe', ['order_id' => $orders['WaitingForUserConfirmation']->id])->assertViewHas('state', 'Confirmednow');
        $this->assertSame('Confirmed', $orders['WaitingForUserConfirmation']->fresh()->status);
        $this->post('/stripe', ['order_id' => $orders['Canceled']->id])->assertViewHas('state', 'Canceled');
        $this->post('/stripe', ['order_id' => $orders['Confirmed']->id])->assertViewHas('state', 'Confirmed');
        $this->post('/stripe', ['order_id' => $orders['Delivered']->id])->assertViewHas('state', 'Delivered');
    }
}
