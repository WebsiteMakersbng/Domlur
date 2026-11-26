<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\Locality;
use Database\Seeders\MarketplaceCategorySeeder;

/** The home page "Featured" row: the newest eligible listing of each featured category, in one request. */
class MarketplaceFeaturedTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.enabled' => true]);
        $this->seed(MarketplaceCategorySeeder::class);
    }

    private function listing(string $category, string $title, string $status = 'published', int $daysAgo = 1): CatalogListing
    {
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $loc = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);

        return CatalogListing::create([
            'category_id' => CatalogCategory::where('slug', $category)->value('id'), 'city_id' => $city->id, 'locality_id' => $loc->id,
            'title' => $title, 'slug' => str($title)->slug().'-'.uniqid(), 'summary' => 'A listing', 'attributes' => [],
            'status' => $status, 'published_at' => now()->subDays($daysAgo), 'refreshed_at' => now()->subDays($daysAgo),
        ]);
    }

    public function test_it_returns_the_newest_listing_of_each_featured_category_in_order(): void
    {
        $this->listing('home-services', 'Old plumber', daysAgo: 9);
        $this->listing('home-services', 'New plumber', daysAgo: 1);
        $this->listing('restaurants', 'Cafe', daysAgo: 5);
        $this->listing('vehicles', 'A car');   // not a featured category

        $titles = collect($this->getJson('/api/v1/marketplace/featured')->assertOk()->json('data'))->pluck('title')->all();

        $this->assertSame(['Cafe', 'New plumber'], $titles, 'configured category order, newest per category, other categories left out');
    }

    public function test_drafts_and_other_ineligible_listings_are_never_featured(): void
    {
        $this->listing('restaurants', 'Draft cafe', status: 'draft');
        $this->listing('gyms-fitness', 'Live gym');

        $titles = collect($this->getJson('/api/v1/marketplace/featured')->assertOk()->json('data'))->pluck('title')->all();

        $this->assertSame(['Live gym'], $titles);
    }

    public function test_it_is_not_available_when_the_marketplace_is_off(): void
    {
        config(['marketplace.enabled' => false]);

        $this->getJson('/api/v1/marketplace/featured')->assertNotFound();
    }
}
