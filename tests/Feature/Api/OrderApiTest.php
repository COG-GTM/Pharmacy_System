<?php

namespace Tests\Feature\Api;

use App\Models\Order;
use App\Models\Prescription;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\DatabaseTestCase;

class OrderApiTest extends DatabaseTestCase
{
    public function test_client_lists_and_views_own_orders_with_medicines()
    {
        $area = $this->createArea(['address' => '12 Pharmacy Road']);
        $pharmacy = $this->createPharmacy(['area_id' => $area->id, 'pharmacy_name' => 'Seif']);
        $client = $this->createClient();
        $order = $this->createOrder($pharmacy, $client, ['status' => 'Processing']);
        Order::createOrderMedicine($order, [3], [$this->createMedicine(['name' => 'Aspirin', 'price' => 5])->id]);
        $this->createOrder($pharmacy, $this->createClient());
        $token = $this->oidcToken(['email' => $client->user->email]);

        $this->withToken($token)->getJson('/api/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'Processing')
            ->assertJsonPath('data.0.pharmacy.name', 'Seif')
            ->assertJsonPath('data.0.pharmacy.address', '12 Pharmacy Road')
            ->assertJsonPath('data.0.medicines.0.name', 'Aspirin')
            ->assertJsonPath('data.0.medicines.0.quantity', 3)
            ->assertJsonPath('data.0.medicines.0.total_price', 15);

        $this->withToken($token)->getJson("/api/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Order details')
            ->assertJsonPath('data.status', 'Processing');
    }

    public function test_order_creation_requires_own_address_and_prescriptions()
    {
        $client = $this->createClient();
        $address = $this->createAddress($client, $this->createArea());
        $foreign = $this->createAddress($this->createClient(), $this->createArea());
        $token = $this->oidcToken(['email' => $client->user->email]);

        $this->withToken($token)->postJson('/api/orders', ['delivering_address_id' => $foreign->id])
            ->assertStatus(400)
            ->assertJsonPath('message', 'address id does not belong to this user');
        $this->withToken($token)->postJson('/api/orders', ['delivering_address_id' => $address->id])
            ->assertStatus(400)
            ->assertJsonPath('message', 'No prescriptions');
    }

    public function test_new_order_prescriptions_are_replaced_on_update()
    {
        Storage::fake();
        $client = $this->createClient();
        $order = $this->createOrder($this->createPharmacy(), $client);
        Prescription::create(['order_id' => $order->id, 'image' => 'image-old.jpg']);
        Storage::put('public/images/prescriptions/image-old.jpg', 'old');

        $this->withToken($this->oidcToken(['email' => $client->user->email]))
            ->put("/api/orders/{$order->id}", ['prescriptions' => [UploadedFile::fake()->create('rx.jpg', 10, 'image/jpeg')]], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('message', 'Order updated successfully');

        $this->assertSame(['image-rx.jpg'], Prescription::where('order_id', $order->id)->pluck('image')->all());
        Storage::assertMissing('public/images/prescriptions/image-old.jpg');
        Storage::assertExists('public/images/prescriptions/image-rx.jpg');
    }
}
