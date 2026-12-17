<?php

namespace Tests\Feature\Dashboard;

use App\Models\Address;
use App\Models\Client;
use App\Models\User;
use Tests\DatabaseTestCase;

class ClientManagementTest extends DatabaseTestCase
{
    public function test_admin_lists_clients_and_addresses()
    {
        $this->signIn('admin');
        $client = $this->createClient(['name' => 'Salma']);
        $this->createAddress($client, $this->createArea(), ['street_name' => 'Nile Street']);

        $this->get('/clients')->assertOk()->assertViewIs('clients.index')->assertViewHas('areas');
        $this->app->forgetInstance('datatables.request');
        $this->getJson('/clients', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->app->forgetInstance('datatables.request');
        $this->get('/addresses')->assertOk()->assertViewIs('addresses.index');
        $this->app->forgetInstance('datatables.request');
        $this->getJson('/addresses', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJsonPath('recordsTotal', 1);
    }

    public function test_admin_registers_client_with_client_role()
    {
        $this->signIn('admin');

        $this->post('/clients', [
            'name' => 'Salma',
            'email' => 'salma@example.test',
            'password' => 'secret1',
            'password_confirmation' => 'secret1',
            'id' => '29001017777777',
            'gender' => 'Female',
            'date_of_birth' => '1995-05-05',
            'phone' => '01012345678',
        ])->assertRedirect(route('clients.index'))->assertSessionHas('success');

        $client = Client::findOrFail(29001017777777);
        $this->assertTrue($client->user->hasRole('client'));
        $this->assertSame('default-avatar.jpg', $client->avatar_image);
    }

    public function test_client_registration_rejects_invalid_phone()
    {
        $this->signIn('admin');

        $this->post('/clients', ['name' => 'Salma', 'phone' => '0123', 'gender' => 'Other'])
            ->assertSessionHasErrors(['phone', 'gender', 'email', 'password', 'id']);
    }

    public function test_client_details_include_addresses_with_area_names()
    {
        $this->signIn('admin');
        $client = $this->createClient();
        $this->createAddress($client, $this->createArea(['name' => 'Dokki']));

        $this->getJson("/clients/{$client->id}")
            ->assertOk()
            ->assertJsonPath('user.id', $client->user_id)
            ->assertJsonPath('addresses.0.area_name', 'Dokki');
    }

    public function test_admin_updates_and_deletes_client()
    {
        $this->signIn('admin');
        $client = $this->createClient();

        $this->put("/clients/{$client->id}", [
            'id' => $client->id,
            'name' => 'Renamed',
            'email' => 'renamed@example.test',
            'user_id' => $client->user_id,
            'gender' => 'Male',
            'date_of_birth' => '1980-02-02',
            'phone' => '01112345678',
        ])->assertRedirect(route('clients.index'))->assertSessionHas('success');
        $this->assertSame('Male', $client->fresh()->gender);
        $this->assertSame('Renamed', $client->user->fresh()->name);

        $this->delete("/clients/{$client->id}")->assertSessionHas('success');
        $this->assertNull(Client::find($client->id));
        $this->assertNull(User::find($client->user_id));
    }

    public function test_admin_manages_client_addresses()
    {
        $this->signIn('admin');
        $client = $this->createClient();
        $area = $this->createArea();
        $payload = ['client_id' => $client->id, 'area_id' => $area->id, 'street_name' => 'Tahrir', 'building_number' => 4, 'floor_number' => 1, 'flat_number' => 2];

        $this->post('/addresses', $payload + ['is_main' => 'on'])->assertRedirect(route('clients.index'))->assertSessionHas('success');
        $address = Address::where('street_name', 'Tahrir')->firstOrFail();
        $this->assertSame(1, (int) $address->is_main);

        $this->getJson("/addresses/{$address->id}")->assertOk()->assertJsonPath('address.0.street_name', 'Tahrir');

        $this->put("/addresses/{$address->id}", array_merge($payload, ['street_name' => 'Ramses']))->assertSessionHas('success');
        $this->assertSame('Ramses', $address->fresh()->street_name);
        $this->assertSame(0, (int) $address->fresh()->is_main);

        $this->delete("/addresses/{$address->id}")->assertSessionHas('success');
        $this->assertNull(Address::find($address->id));
    }
}
