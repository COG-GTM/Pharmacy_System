<?php

namespace Tests\Unit\Models;

use App\Models\Order;
use Tests\DatabaseTestCase;

class OrderTest extends DatabaseTestCase
{
    public function test_total_price_sums_quantity_times_price_and_converts_cents_to_dollars()
    {
        $paracetamol = $this->createMedicine(['price' => 250]);
        $ibuprofen = $this->createMedicine(['name' => 'Ibuprofen', 'price' => 1000]);

        $this->assertSame(25.0, Order::totalPrice([2, 2], [$paracetamol->id, $ibuprofen->id]));
    }

    public function test_total_price_is_zero_without_medicines()
    {
        $this->assertSame(0, Order::totalPrice([], null));
    }

    public function test_create_order_medicine_attaches_medicines_with_their_quantities()
    {
        $client = $this->createClient();
        $order = $this->createOrder($this->createPharmacy(), $client);
        $first = $this->createMedicine();
        $second = $this->createMedicine(['name' => 'Ibuprofen']);

        Order::createOrderMedicine($order, [3, 1], [$first->id, $second->id]);

        $quantities = $order->medicines()->get()->pluck('pivot.quantity', 'id')->all();
        $this->assertSame([$first->id => 3, $second->id => 1], $quantities);
    }

    public function test_update_order_medicine_attaches_new_lines_and_ignores_missing_list()
    {
        $order = $this->createOrder($this->createPharmacy(), $this->createClient());
        $medicine = $this->createMedicine();

        Order::updateOrderMedicine($order, 0, null);
        $this->assertCount(0, $order->medicines);

        Order::updateOrderMedicine($order, [4], [$medicine->id]);
        $this->assertSame(4, $order->medicines()->first()->pivot->quantity);
    }

    public function test_relationships_resolve_related_records()
    {
        $area = $this->createArea();
        $pharmacy = $this->createPharmacy(['area_id' => $area->id]);
        $doctor = $this->createDoctor($pharmacy);
        $client = $this->createClient();
        $address = $this->createAddress($client, $area);
        $order = $this->createOrder($pharmacy, $client, ['doctor_id' => $doctor->id, 'delivering_address_id' => $address->id]);

        $this->assertTrue($order->pharmacy->is($pharmacy));
        $this->assertTrue($order->doctor->is($doctor));
        $this->assertTrue($order->user->is($client->user));
        $this->assertTrue($order->address->is($address));
    }
}
