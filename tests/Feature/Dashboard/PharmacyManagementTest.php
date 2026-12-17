<?php

namespace Tests\Feature\Dashboard;

use App\Models\Pharmacy;
use App\Models\User;
use Tests\DatabaseTestCase;

class PharmacyManagementTest extends DatabaseTestCase
{
    public function test_admin_lists_pharmacies()
    {
        $this->signIn('admin');
        $this->createPharmacy(['pharmacy_name' => 'Seif']);

        $this->get('/pharmacies')->assertOk()->assertViewIs('pharmacy.index')->assertViewHas('areas');
        $this->app->forgetInstance('datatables.request');
        $this->getJson('/pharmacies', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('data.0.pharmacy_name', 'Seif');
    }

    public function test_admin_creates_pharmacy_with_owner_account()
    {
        $this->signIn('admin');
        $area = $this->createArea();

        $this->post('/pharmacies', [
            'id' => '29001019999999',
            'pharmacy_name' => 'Ezaby',
            'name' => 'Owner',
            'email' => 'owner@example.test',
            'password' => 'secret1',
            'area_id' => $area->id,
            'priority' => 3,
        ])->assertRedirect(route('pharmacies.index'))->assertSessionHas('success');

        $pharmacy = Pharmacy::where('pharmacy_name', 'Ezaby')->firstOrFail();
        $this->assertSame('default-avatar.jpg', $pharmacy->avatar_image);
        $this->assertTrue($pharmacy->user->hasRole('pharmacy'));
    }

    public function test_pharmacy_details_and_update_keep_area_and_priority_for_pharmacy_owner()
    {
        $this->signIn('admin');
        $pharmacy = $this->createPharmacy(['priority' => 2]);
        $otherArea = $this->createArea();

        $this->getJson("/pharmacies/{$pharmacy->id}")
            ->assertOk()
            ->assertJsonPath('pharmacy.pharmacy_name', 'Test Pharmacy')
            ->assertJsonPath('user.id', $pharmacy->user_id);

        $this->put("/pharmacies/{$pharmacy->id}", [
            'id' => (string) $pharmacy->id,
            'pharmacy_name' => 'Renamed',
            'name' => 'Owner Renamed',
            'email' => $pharmacy->user->email,
            'user_id' => $pharmacy->user_id,
            'password' => 'secret1',
            'area_id' => $otherArea->id,
            'priority' => 9,
        ])->assertRedirect(route('pharmacies.index'))->assertSessionHas('success');

        $pharmacy->refresh();
        $this->assertSame('Renamed', $pharmacy->pharmacy_name);
        $this->assertSame(2, (int) $pharmacy->priority);
        $this->assertSame('Owner Renamed', $pharmacy->user->name);
    }

    public function test_pharmacy_with_active_orders_cannot_be_deleted()
    {
        $this->signIn('admin');
        $pharmacy = $this->createPharmacy();
        $this->createOrder($pharmacy, $this->createClient(), ['status' => 'Processing']);

        $this->from('/pharmacies')->delete("/pharmacies/{$pharmacy->id}")->assertSessionHas('error');

        $this->assertNotNull(Pharmacy::find($pharmacy->id));
    }

    public function test_pharmacy_is_soft_deleted_with_its_doctors_and_can_be_restored()
    {
        $this->signIn('admin');
        $pharmacy = $this->createPharmacy();
        $doctor = $this->createDoctor($pharmacy);

        $this->from('/pharmacies')->delete("/pharmacies/{$pharmacy->id}")->assertSessionHas('success');
        $this->assertNull(Pharmacy::find($pharmacy->id));
        $this->assertNull(User::find($doctor->user_id));

        $this->from('/pharmacies')->get("/pharmacies/restore/{$pharmacy->id}")->assertRedirect('/pharmacies');
        $this->assertNotNull(Pharmacy::find($pharmacy->id));
    }
}
