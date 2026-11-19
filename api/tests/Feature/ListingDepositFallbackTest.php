<?php

namespace Tests\Feature;

class ListingDepositFallbackTest extends ApiTestCase
{
    public function test_move_in_total_assumes_3x_rent_when_deposit_is_unset(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($pm, ['rent' => 20000, 'deposit' => null, 'maintenance' => 500]);

        $this->assertSame(60000, $listing->typicalDeposit());
        $this->assertSame(80500, $listing->moveInTotal()); // 20000 + 60000 + 500

        $this->getJson("/api/v1/listings/{$listing->id}")
            ->assertOk()
            ->assertJsonPath('data.listing.deposit', null)
            ->assertJsonPath('data.listing.typical_deposit', 60000)
            ->assertJsonPath('data.listing.deposit_is_estimated', true)
            ->assertJsonPath('data.listing.move_in_total', 80500);
    }

    public function test_move_in_total_uses_the_real_deposit_when_the_pm_set_one(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($pm, ['rent' => 20000, 'deposit' => 15000, 'maintenance' => 0]);

        $this->assertSame(15000, $listing->typicalDeposit());
        $this->assertSame(35000, $listing->moveInTotal());

        $this->getJson("/api/v1/listings/{$listing->id}")
            ->assertOk()
            ->assertJsonPath('data.listing.deposit', 15000)
            ->assertJsonPath('data.listing.typical_deposit', 15000)
            ->assertJsonPath('data.listing.deposit_is_estimated', false);
    }
}
