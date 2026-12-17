<?php

namespace Tests\Feature\Dashboard;

use App\Models\Doctor;
use Tests\DatabaseTestCase;

class DoctorManagementTest extends DatabaseTestCase
{
    public function test_doctor_index_scopes_pharmacies_by_role()
    {
        $pharmacy = $this->createPharmacy();
        $this->createDoctor($this->createPharmacy());
        $doctor = $this->createDoctor($pharmacy);

        $this->signIn('admin');
        $this->app->forgetInstance('datatables.request');
        $this->get('/doctors')->assertOk()->assertViewHas('pharmacies', fn ($pharmacies) => $pharmacies->count() === 2);
        $this->app->forgetInstance('datatables.request');
        $this->getJson('/doctors', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJsonPath('recordsTotal', 2);

        $this->signIn($pharmacy->user);
        $this->app->forgetInstance('datatables.request');
        $this->get('/doctors')->assertOk()->assertViewHas('pharmacies', fn ($pharmacies) => $pharmacies->pluck('id')->all() === [$pharmacy->id]);
        $this->app->forgetInstance('datatables.request');
        $this->getJson('/doctors', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.id', $doctor->id);

        $this->signIn($doctor->user);
        $this->app->forgetInstance('datatables.request');
        $this->get('/doctors')->assertOk()->assertViewHas('doctors', fn ($found) => $found->is($doctor));
        $this->app->forgetInstance('datatables.request');
        $this->getJson('/doctors', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.id', $doctor->id);
    }

    public function test_pharmacy_creates_banned_doctor()
    {
        $pharmacy = $this->createPharmacy();
        $this->signIn($pharmacy->user);

        $this->post('/doctors', [
            'id' => '29001018888888',
            'pharmacy_id' => $pharmacy->id,
            'name' => 'Dr Test',
            'email' => 'doctor@example.test',
            'password' => 'secret1',
            'is_banned' => 1,
        ])->assertRedirect(route('doctors.index'))->assertSessionHas('success');

        $doctor = Doctor::findOrFail(29001018888888);
        $this->assertTrue($doctor->user->hasRole('doctor'));
        $this->assertTrue($doctor->user->isBanned());
        $this->assertSame(1, (int) $doctor->is_banned);
    }

    public function test_doctor_details_include_pharmacy_owner_users()
    {
        $pharmacy = $this->createPharmacy();
        $doctor = $this->createDoctor($pharmacy);
        $this->signIn('admin');

        $response = $this->getJson("/doctors/{$doctor->id}")->assertOk();

        $this->assertEqualsCanonicalizing([$doctor->user_id, $pharmacy->user_id], array_column($response->json('users'), 'id'));

        $this->signIn($doctor->user);
        $this->getJson("/doctors/{$doctor->id}")->assertOk()->assertJsonPath('pharmacies.0.id', $pharmacy->id);
    }

    public function test_doctor_update_changes_account_details()
    {
        $pharmacy = $this->createPharmacy();
        $doctor = $this->createDoctor($pharmacy);
        $this->signIn('admin');

        $this->put("/doctors/{$doctor->id}", [
            'id' => (string) $doctor->id,
            'pharmacy_id' => $pharmacy->id,
            'name' => 'Dr Renamed',
            'email' => 'renamed@example.test',
            'user_id' => $doctor->user_id,
            'password' => 'secret1',
        ])->assertRedirect(route('doctors.index'))->assertSessionHas('success');

        $this->assertSame('Dr Renamed', $doctor->user->fresh()->name);
        $this->assertSame('renamed@example.test', $doctor->user->fresh()->email);
    }

    public function test_doctor_can_be_banned_unbanned_and_deleted()
    {
        $pharmacy = $this->createPharmacy();
        $doctor = $this->createDoctor($pharmacy);
        $this->signIn($pharmacy->user);

        $this->from('/doctors')->post("/doctors/{$doctor->id}/ban")->assertRedirect('/doctors');
        $this->assertTrue($doctor->user->fresh()->isBanned());
        $this->assertSame(1, (int) $doctor->fresh()->is_banned);

        $this->from('/doctors')->post("/doctors/{$doctor->id}/unban")->assertRedirect('/doctors');
        $this->assertFalse($doctor->user->fresh()->isBanned());

        $this->delete("/doctors/{$doctor->id}")->assertRedirect(route('doctors.index'))->assertSessionHas('success');
        $this->assertNull(Doctor::find($doctor->id));
    }
}
