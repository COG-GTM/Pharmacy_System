<?php

namespace Tests;

use App\Models\Address;
use App\Models\Area;
use App\Models\Client;
use App\Models\Doctor;
use App\Models\Medicine;
use App\Models\Order;
use App\Models\Pharmacy;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Traits\OidcTokens;
use Tests\Traits\UsesSqliteSchema;

abstract class DatabaseTestCase extends TestCase
{
    use OidcTokens, UsesSqliteSchema;

    protected const COUNTRY_ID = 818;

    private static int $nationalId = 29001010000000;

    private static int $areaId = 10000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->setUpSqliteSchema();

        DB::table('countries')->insert(['id' => self::COUNTRY_ID, 'name' => 'Egypt', 'iso_3166_2' => 'EG']);
    }

    /**
     * Start an OIDC dashboard session for the user, creating one with the given role when a role name is passed.
     */
    protected function signIn(User|string $user): User
    {
        if (is_string($user)) {
            $role = $user;
            $user = User::factory()->create();
            $user->assignRole($role);
        }

        $this->withSession(['oidc' => ['id_token' => $this->oidcToken(['email' => $user->email])]]);

        return $user;
    }

    protected function nextNationalId(): int
    {
        return ++self::$nationalId;
    }

    protected function createArea(array $attributes = []): Area
    {
        return Area::create(array_merge([
            'id' => ++self::$areaId,
            'name' => 'Nasr City',
            'address' => '1 Test Street',
            'country_id' => self::COUNTRY_ID,
        ], $attributes));
    }

    protected function createPharmacy(array $attributes = [], ?User $user = null): Pharmacy
    {
        $user ??= User::factory()->create();
        $user->assignRole('pharmacy');

        return Pharmacy::create(array_merge([
            'id' => $this->nextNationalId(),
            'user_id' => $user->id,
            'pharmacy_name' => 'Test Pharmacy',
            'avatar_image' => 'default-avatar.jpg',
            'area_id' => $attributes['area_id'] ?? $this->createArea()->id,
            'priority' => 1,
        ], $attributes));
    }

    protected function createDoctor(Pharmacy $pharmacy, array $attributes = []): Doctor
    {
        $user = User::factory()->create();
        $user->assignRole('doctor');

        return Doctor::create(array_merge([
            'id' => $this->nextNationalId(),
            'user_id' => $user->id,
            'pharmacy_id' => $pharmacy->id,
            'avatar_image' => 'default-avatar.jpg',
            'is_banned' => 0,
        ], $attributes));
    }

    protected function createClient(array $userAttributes = []): Client
    {
        $user = User::factory()->create($userAttributes);
        $user->assignRole('client');

        return Client::create([
            'id' => $this->nextNationalId(),
            'user_id' => $user->id,
            'gender' => 'Female',
            'date_of_birth' => '1990-01-01',
            'avatar_image' => 'default-avatar.jpg',
            'phone' => '01012345678',
        ]);
    }

    protected function createAddress(Client $client, Area $area, array $attributes = []): Address
    {
        return Address::create(array_merge([
            'client_id' => $client->id,
            'area_id' => $area->id,
            'street_name' => 'Main Street',
            'building_number' => 10,
            'floor_number' => 2,
            'flat_number' => 5,
            'is_main' => 1,
        ], $attributes));
    }

    protected function createMedicine(array $attributes = []): Medicine
    {
        return Medicine::create(array_merge([
            'name' => 'Paracetamol',
            'type' => 'tablet',
            'quantity' => 100,
            'price' => 250,
        ], $attributes));
    }

    protected function createOrder(Pharmacy $pharmacy, Client $client, array $attributes = []): Order
    {
        return Order::create(array_merge([
            'user_id' => $client->user_id,
            'pharmacy_id' => $pharmacy->id,
            'status' => 'New',
            'is_insured' => 0,
            'creator_type' => 'pharmacy',
            'price' => 0,
        ], $attributes));
    }
}
