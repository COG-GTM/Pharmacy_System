<?php

namespace Tests\Feature\Api;

use App\Models\Address;
use Tests\DatabaseTestCase;

class ClientApiTest extends DatabaseTestCase
{
    public function test_client_reads_and_updates_profile()
    {
        $client = $this->createClient(['name' => 'Hana']);
        $token = $this->oidcToken(['email' => $client->user->email]);

        $this->withToken($token)->getJson("/api/client/{$client->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Hana')
            ->assertJsonPath('data.gender', 'Female');

        $this->withToken($token)->putJson("/api/client/{$client->id}", [
            'name' => 'Hana Updated',
            'gender' => 'Female',
            'date_of_birth' => '1991-01-01',
            'phone' => '01512345678',
        ])->assertOk()
            ->assertJsonPath('message', 'Client updated successfully')
            ->assertJsonPath('data.name', 'Hana Updated')
            ->assertJsonPath('data.phone', '01512345678');
    }

    public function test_client_cannot_change_email_through_profile_update()
    {
        $client = $this->createClient();

        $this->withToken($this->oidcToken(['email' => $client->user->email]))
            ->putJson("/api/client/{$client->id}", ['name' => 'Hana', 'email' => 'new@example.test', 'gender' => 'Female', 'date_of_birth' => '1991-01-01', 'phone' => '01512345678'])
            ->assertJsonValidationErrors('email');
    }

    public function test_client_address_book_crud()
    {
        $client = $this->createClient(['name' => 'Hana']);
        $area = $this->createArea();
        $token = $this->oidcToken(['email' => $client->user->email]);
        $payload = ['area_id' => $area->id, 'street_name' => 'Corniche', 'building_number' => 7, 'floor_number' => 3, 'flat_number' => 9, 'is_main' => true];

        $this->withToken($token)->getJson('/api/address')->assertNotFound();

        $this->withToken($token)->postJson('/api/address', $payload)
            ->assertOk()
            ->assertJsonPath('data.Client_name', 'Hana')
            ->assertJsonPath('data.Main_street', 'yes');
        $address = Address::firstOrFail();

        $this->withToken($token)->getJson('/api/address')->assertOk()->assertJsonPath('data.0.Street_name', 'Corniche');
        $this->withToken($token)->getJson("/api/address/{$address->id}")->assertOk()->assertJsonPath('data.Address_id', $address->id);

        $this->withToken($token)->putJson("/api/address/{$address->id}", array_merge($payload, ['is_main' => false, 'street_name' => 'Pyramids']))
            ->assertOk()
            ->assertJsonPath('data.Street_name', 'Pyramids')
            ->assertJsonPath('data.Main_street', 'no');

        $this->withToken($token)->deleteJson("/api/address/{$address->id}")->assertOk();
        $this->withToken($token)->deleteJson("/api/address/{$address->id}")->assertNotFound();
        $this->withToken($token)->getJson("/api/address/{$address->id}")->assertNotFound();
    }

    public function test_client_cannot_read_another_clients_address()
    {
        $client = $this->createClient();
        $other = $this->createAddress($this->createClient(), $this->createArea());

        $this->withToken($this->oidcToken(['email' => $client->user->email]))
            ->getJson("/api/address/{$other->id}")
            ->assertNotFound();
    }
}
