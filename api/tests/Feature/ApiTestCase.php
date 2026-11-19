<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Listing;
use App\Models\Locality;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class ApiTestCase extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(array $roles = ['tenant'], array $attrs = []): User
    {
        $user = User::create(array_merge([
            'name' => 'Test User',
            'phone' => '98'.random_int(10000000, 99999999),
            'email' => 'user'.uniqid().'@example.test',
            'status' => 'active',
        ], $attrs));

        $user->roles()->attach(Role::whereIn('slug', $roles)->pluck('id'));

        return $user;
    }

    protected function makeListing(User $owner, array $attrs = []): Listing
    {
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $locality = Locality::firstOrCreate(
            ['city_id' => $city->id, 'slug' => 'koramangala'],
            ['name' => 'Koramangala']
        );

        return Listing::create(array_merge([
            'owner_id' => $owner->id,
            'type' => 'flat',
            'city_id' => $city->id,
            'locality_id' => $locality->id,
            'title' => 'Test Listing',
            'slug' => 'test-listing-'.uniqid(),
            'rent' => 20000,
            'deposit' => 40000,
            'status' => 'approved',
        ], $attrs));
    }
}
