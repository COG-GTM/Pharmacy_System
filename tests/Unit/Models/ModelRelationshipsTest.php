<?php

namespace Tests\Unit\Models;

use App\Models\Prescription;
use App\Models\User;
use Tests\DatabaseTestCase;

class ModelRelationshipsTest extends DatabaseTestCase
{
    public function test_area_lists_its_pharmacies_and_addresses()
    {
        $area = $this->createArea();
        $pharmacy = $this->createPharmacy(['area_id' => $area->id]);
        $address = $this->createAddress($this->createClient(), $area);

        $this->assertTrue($area->pharmacies->first()->is($pharmacy));
        $this->assertTrue($area->address()->first()->is($address));
        $this->assertTrue($pharmacy->area->is($area));
    }

    public function test_pharmacy_owner_doctors_and_orders_are_linked()
    {
        $pharmacy = $this->createPharmacy();
        $doctor = $this->createDoctor($pharmacy);
        $order = $this->createOrder($pharmacy, $this->createClient());

        $this->assertTrue($pharmacy->user->pharmacy->is($pharmacy));
        $this->assertTrue($pharmacy->user->owns->is($pharmacy));
        $this->assertTrue($pharmacy->doctors->first()->is($doctor));
        $this->assertTrue($pharmacy->orders->first()->is($order));
        $this->assertTrue($doctor->pharmacy->is($pharmacy));
        $this->assertTrue($doctor->user->doctor->is($doctor));
    }

    public function test_client_addresses_and_orders_are_linked_through_user()
    {
        $client = $this->createClient();
        $address = $this->createAddress($client, $this->createArea());
        $order = $this->createOrder($this->createPharmacy(), $client);

        $this->assertTrue($client->user->client->is($client));
        $this->assertTrue($client->address->first()->is($address));
        $this->assertTrue($address->client->is($client));
        $this->assertTrue($client->user->orders->first()->is($order));
    }

    public function test_prescription_belongs_to_order()
    {
        $order = $this->createOrder($this->createPharmacy(), $this->createClient());
        $prescription = Prescription::create(['order_id' => $order->id, 'image' => 'image-scan.jpg']);

        $this->assertTrue($prescription->order->is($order));
    }

    public function test_user_role_helpers_and_verification_email()
    {
        $user = new User(['email' => 'someone@example.test']);
        $user->role = 'admin';

        $this->assertTrue($user->isAdmin());
        $this->assertFalse($user->isPharmacy());
        $this->assertSame('someone@example.test', $user->getEmailForVerification());
    }
}
