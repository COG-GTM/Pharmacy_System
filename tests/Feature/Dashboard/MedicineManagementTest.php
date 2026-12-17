<?php

namespace Tests\Feature\Dashboard;

use App\Models\Medicine;
use App\Models\Order;
use Tests\DatabaseTestCase;

class MedicineManagementTest extends DatabaseTestCase
{
    public function test_staff_list_medicines()
    {
        $this->signIn($this->createDoctor($this->createPharmacy())->user);
        $this->createMedicine(['name' => 'Aspirin']);

        $this->get('/medicines')->assertOk()->assertViewIs('medicine.index');
        $this->app->forgetInstance('datatables.request');
        $this->getJson('/medicines', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Aspirin');
    }

    public function test_medicine_is_created_and_shown()
    {
        $this->signIn('pharmacy');

        $this->post('/medicines', ['name' => 'Aspirin', 'type' => 'tablet', 'quantity' => 20, 'price' => '12.50'])
            ->assertRedirect(route('medicines.index'));
        $medicine = Medicine::where('name', 'Aspirin')->firstOrFail();

        $this->getJson("/medicines/{$medicine->id}")->assertOk()->assertJsonPath('medicine.0.type', 'tablet');
    }

    public function test_medicine_validation_rejects_bad_price_and_zero_quantity()
    {
        $this->signIn('admin');

        $this->post('/medicines', ['name' => 'Aspirin', 'type' => 'tablet', 'quantity' => 0, 'price' => '1.234'])
            ->assertSessionHasErrors(['quantity', 'price']);
        $this->assertSame(0, Medicine::count());
    }

    public function test_admin_edits_and_updates_medicine()
    {
        $this->signIn('admin');
        $medicine = $this->createMedicine();

        $this->get("/medicines/{$medicine->id}/edit")->assertOk()->assertViewHas('medicine', fn ($m) => $m->is($medicine));
        $this->put("/medicines/{$medicine->id}", ['name' => 'Panadol', 'type' => 'syrup', 'quantity' => 5, 'price' => '30'])
            ->assertRedirect(route('medicines.index'));

        $this->assertSame('Panadol', $medicine->fresh()->name);
    }

    public function test_medicine_used_in_an_order_cannot_be_deleted()
    {
        $this->signIn('admin');
        $used = $this->createMedicine();
        $unused = $this->createMedicine(['name' => 'Unused']);
        $order = $this->createOrder($this->createPharmacy(), $this->createClient());
        Order::createOrderMedicine($order, [1], [$used->id]);

        $this->delete("/medicines/{$used->id}")->assertSessionHas('error');
        $this->assertNotNull($used->fresh());

        $this->delete("/medicines/{$unused->id}")->assertRedirect(route('medicines.index'));
        $this->assertNull($unused->fresh());
    }
}
