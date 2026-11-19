<?php

namespace Tests\Feature;

class ListingDepositFilterTest extends ApiTestCase
{
    public function test_deposit_range_filters_exclude_listings_outside_the_range_or_with_no_deposit_set(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $lowDeposit = $this->makeListing($owner, ['title' => 'Low', 'deposit' => 10000]);
        $midDeposit = $this->makeListing($owner, ['title' => 'Mid', 'slug' => 'mid', 'deposit' => 40000]);
        $highDeposit = $this->makeListing($owner, ['title' => 'High', 'slug' => 'high', 'deposit' => 100000]);
        $noDeposit = $this->makeListing($owner, ['title' => 'None', 'slug' => 'none', 'deposit' => null]);

        $response = $this->getJson('/api/v1/listings?deposit_min=20000&deposit_max=60000');

        $ids = collect($response->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($midDeposit->id));
        $this->assertFalse($ids->contains($lowDeposit->id));
        $this->assertFalse($ids->contains($highDeposit->id));
        $this->assertFalse($ids->contains($noDeposit->id));
    }
}
