<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Locality;

class ListingPgTypeTest extends ApiTestCase
{
    private function localityId(): int
    {
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $locality = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'koramangala'], ['name' => 'Koramangala']);

        return $locality->id;
    }

    public function test_pm_can_create_a_pg_listing_with_meals_included(): void
    {
        $pm = $this->makeUser(['property_manager']);

        $response = $this->actingAs($pm)->postJson('/api/v1/listings', [
            'type'          => 'pg',
            'locality_id'   => $this->localityId(),
            'meals_included' => true,
            'spots'         => 3,
            'pg_sharing'    => [
                ['sharing' => 2, 'rent' => 9000, 'deposit' => 18000],
                ['sharing' => 3, 'rent' => 7000],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.listing.type', 'pg')
            ->assertJsonPath('data.listing.type_label', 'PG Available')
            ->assertJsonPath('data.listing.meals_included', true)
            // listings.rent should be set to the min sharing tier rent (7000).
            ->assertJsonPath('data.listing.rent', 7000)
            ->assertJsonCount(2, 'data.listing.pg_sharing_options');
    }

    public function test_pm_can_update_a_listing_to_pg_and_toggle_meals_included(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($pm, ['type' => 'flat']);

        $this->actingAs($pm)
            ->putJson("/api/v1/listings/{$listing->id}", ['type' => 'pg', 'meals_included' => false])
            ->assertOk()
            ->assertJsonPath('data.listing.type', 'pg')
            ->assertJsonPath('data.listing.meals_included', false);
    }
}
