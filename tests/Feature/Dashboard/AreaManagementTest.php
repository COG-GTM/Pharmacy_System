<?php

namespace Tests\Feature\Dashboard;

use App\Models\Area;
use Tests\DatabaseTestCase;

class AreaManagementTest extends DatabaseTestCase
{
    public function test_admin_sees_area_index_and_ajax_listing()
    {
        $this->signIn('admin');
        $this->createArea(['name' => 'Heliopolis']);

        $this->get('/areas')->assertOk()->assertViewIs('area.index')->assertViewHas('countries');
        $this->app->forgetInstance('datatables.request');
        $this->getJson('/areas', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.name', 'Heliopolis');
    }

    public function test_non_admin_cannot_manage_areas()
    {
        $this->signIn('pharmacy');

        $this->get('/areas')->assertForbidden();
    }

    public function test_admin_creates_area_and_validation_rejects_unknown_country()
    {
        $this->signIn('admin');

        $this->post('/areas', ['id' => 11371, 'name' => 'Maadi', 'address' => '9 Road', 'country_id' => self::COUNTRY_ID])
            ->assertRedirect(route('areas.index'))
            ->assertSessionHas('success', 'Area has been Added Successfully!');
        $this->assertDatabaseHas('areas', ['id' => 11371, 'name' => 'Maadi']);

        $this->post('/areas', ['id' => 11372, 'name' => 'Zamalek', 'address' => '3 Road', 'country_id' => 1])
            ->assertSessionHasErrors('country_id');
        $this->assertDatabaseMissing('areas', ['id' => 11372]);
    }

    public function test_admin_views_and_updates_area()
    {
        $this->signIn('admin');
        $area = $this->createArea();

        $this->getJson("/areas/{$area->id}")
            ->assertOk()
            ->assertJsonPath('area.0.name', 'Nasr City')
            ->assertJsonPath('countries.0.name', 'Egypt');

        $this->put("/areas/{$area->id}", ['id' => $area->id, 'name' => 'New Cairo', 'address' => '5 Road', 'country_id' => self::COUNTRY_ID])
            ->assertRedirect(route('areas.index'))
            ->assertSessionHas('success');
        $this->assertSame('New Cairo', $area->fresh()->name);
    }

    public function test_area_delete_is_blocked_while_pharmacies_reference_it()
    {
        $this->signIn('admin');
        $usedArea = $this->createArea();
        $this->createPharmacy(['area_id' => $usedArea->id]);
        $emptyArea = $this->createArea();

        $this->delete("/areas/{$usedArea->id}")->assertSessionHas('error');
        $this->assertNotNull(Area::find($usedArea->id));

        $this->delete("/areas/{$emptyArea->id}")->assertRedirect(route('areas.index'));
        $this->assertNull(Area::find($emptyArea->id));
    }
}
