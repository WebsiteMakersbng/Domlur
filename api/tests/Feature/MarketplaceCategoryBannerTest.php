<?php

namespace Tests\Feature;

use App\Models\CatalogBanner;
use App\Models\CatalogCategory;
use App\Models\City;
use App\Models\Locality;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use App\Rules\BannerPlacement;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Support\Facades\Storage;

/** Category results pages are banner placements of their own ("cat:<slug>") and hold up to three sponsors at once. */
class MarketplaceCategoryBannerTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.enabled' => true]);
        Storage::fake('local');
        $this->seed(MarketplaceCategorySeeder::class);
    }

    private function banner(string $placement, string $status = 'approved', ?Vendor $vendor = null): CatalogBanner
    {
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $loc = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
        $vendor ??= tap(Vendor::create([
            'name' => 'Sponsor '.uniqid(), 'slug' => 'sponsor-'.uniqid(), 'category_id' => CatalogCategory::where('slug', 'vehicles')->value('id'),
            'city_id' => $city->id, 'locality_id' => $loc->id, 'description' => 'A sponsor', 'status' => 'verified', 'submitted_at' => now()->subDay(),
        ]), fn (Vendor $v) => VendorEntitlement::create([
            'vendor_id' => $v->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29),
            'listing_limit' => 5, 'banner_limit' => 5,
        ]));
        Storage::disk('local')->put("banners/{$vendor->id}/b.png", 'x');

        return CatalogBanner::create([
            'vendor_id' => $vendor->id, 'title' => 'Sponsor banner', 'alt_text' => 'A sponsor banner', 'image_path' => "banners/{$vendor->id}/b.png",
            'image_mime' => 'image/png', 'target_url' => 'https://shop.example.com/x', 'placement' => $placement,
            'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(10), 'status' => $status, 'submitted_at' => now()->subDays(2),
        ]);
    }

    private function conflicts(string $placement)
    {
        return CatalogBanner::placementConflicts($placement, now()->subDay(), now()->addDays(10), 0);
    }

    public function test_a_placement_is_a_fixed_strip_or_an_existing_category(): void
    {
        $this->assertTrue(BannerPlacement::isValid('home_top'));
        $this->assertTrue(BannerPlacement::isValid('home_hero'));
        $this->assertTrue(BannerPlacement::isValid('browse_top'));
        $this->assertTrue(BannerPlacement::isValid('cat:vehicles'));
        $this->assertTrue(BannerPlacement::isValid('cat:agriculture-farming'));
        $this->assertFalse(BannerPlacement::isValid('cat:no-such-category'));
        $this->assertFalse(BannerPlacement::isValid('cat:'));
        $this->assertFalse(BannerPlacement::isValid('vehicles'));
        $this->assertFalse(BannerPlacement::isValid(['cat:vehicles']));
        $this->assertFalse(BannerPlacement::isValid(null));
    }

    public function test_the_home_strip_still_holds_one_banner_and_category_pages_hold_three(): void
    {
        $this->banner('home_top');
        $this->assertCount(1, $this->conflicts('home_top'), 'home_top is a single sponsor: a second overlapping banner conflicts');

        foreach (range(1, 2) as $i) {
            $this->banner('cat:vehicles');
            $this->assertCount(0, $this->conflicts('cat:vehicles'), "after $i banners a category placement still has a free slot");
        }
        $this->banner('cat:vehicles');
        $this->assertCount(3, $this->conflicts('cat:vehicles'), 'three approved banners fill the placement');

        // The home carousel rotates up to three sponsors; the single home strip is untouched by it.
        $this->banner('home_hero');
        $this->banner('home_hero');
        $this->assertCount(0, $this->conflicts('home_hero'));
        $this->banner('home_hero');
        $this->assertCount(3, $this->conflicts('home_hero'));

        // Another category is a separate placement with its own three slots.
        $this->assertCount(0, $this->conflicts('cat:pets'));
    }

    public function test_only_approved_showable_banners_of_that_category_are_public(): void
    {
        $a = $this->banner('cat:vehicles');
        $b = $this->banner('cat:vehicles');
        $this->banner('cat:vehicles', 'pending');
        $this->banner('cat:pets');

        $ids = collect($this->getJson('/api/v1/marketplace/banners?placement=cat:vehicles')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $ids);
        $this->assertSame([], $this->getJson('/api/v1/marketplace/banners?placement=cat:jobs')->assertOk()->json('data'));
    }

    public function test_an_unknown_placement_falls_back_to_the_home_strip(): void
    {
        $home = $this->banner('home_top');
        $this->banner('cat:vehicles');

        $ids = collect($this->getJson('/api/v1/marketplace/banners?placement=cat:nope')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame([$home->id], $ids);
    }

    public function test_a_vendor_can_choose_a_category_placement_but_not_an_invented_one(): void
    {
        $owner = $this->makeUser(['user']);
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $loc = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
        $vendor = Vendor::create([
            'name' => 'My biz', 'slug' => 'my-biz-'.uniqid(), 'category_id' => CatalogCategory::where('slug', 'vehicles')->value('id'),
            'city_id' => $city->id, 'locality_id' => $loc->id, 'description' => 'A business', 'status' => 'verified', 'submitted_at' => now()->subDay(),
        ]);
        $vendor->members()->attach($owner->id, ['role' => 'owner']);
        VendorEntitlement::create(['vendor_id' => $vendor->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29), 'listing_limit' => 5, 'banner_limit' => 3]);

        $send = fn (string $placement) => $this->actingAs($owner)->post("/api/v1/vendor/businesses/{$vendor->id}/banners", [
            'title' => 'Weekend offer', 'alt_text' => 'A weekend offer banner', 'target_url' => 'https://shop.example.com/offer', 'placement' => $placement,
            'starts_at' => now()->addDay()->toIso8601String(), 'ends_at' => now()->addDays(10)->toIso8601String(),
            'image' => \Illuminate\Http\UploadedFile::fake()->image('b.png', 970, 90),
        ], ['Accept' => 'application/json']);

        $send('cat:vehicles')->assertCreated()->assertJsonPath('data.placement', 'cat:vehicles');
        $send('cat:made-up')->assertStatus(422);
    }
}
