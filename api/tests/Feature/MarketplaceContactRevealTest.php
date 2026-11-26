<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\CustomerContactReveal;
use App\Models\CustomerEntitlement;
use App\Models\Locality;
use App\Models\MarketplacePlan;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Support\Carbon;

/**
 * Slice 4 — the protected marketplace contact reveal. The property contact flow has its own tests (ContactRevealTest).
 */
class MarketplaceContactRevealTest extends ApiTestCase
{
    private Locality $domlur;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.enabled' => true]);
        $this->seed(MarketplaceCategorySeeder::class);
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $this->domlur = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---- helpers -----------------------------------------------------------

    private function vendor(string $status = 'verified', bool $withContact = true, bool $paid = true): Vendor
    {
        $owner = $this->makeUser(['user']);
        $v = Vendor::create([
            'name' => 'Biz '.uniqid(), 'slug' => 'biz-'.uniqid(), 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'),
            'city_id' => $this->domlur->city_id, 'locality_id' => $this->domlur->id, 'description' => 'A business', 'status' => $status,
            'submitted_at' => now()->subHours(5),
        ]);
        $v->members()->attach($owner->id, ['role' => 'owner']);
        if ($withContact) {
            $v->contact()->create(['phone' => '9811122233', 'email' => 'private@biz.example', 'consent_at' => now()]);
        }
        if ($paid) {
            VendorEntitlement::create(['vendor_id' => $v->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29), 'listing_limit' => 5, 'banner_limit' => 1]);
        }

        return $v;
    }

    private function listing(?Vendor $v = null, array $over = []): CatalogListing
    {
        static $n = 0;
        $n++;
        $v ??= $this->vendor();

        return CatalogListing::create($over + [
            'vendor_id' => $v->id, 'category_id' => $v->category_id, 'city_id' => $v->city_id, 'locality_id' => $v->locality_id,
            'title' => "Reveal listing $n", 'slug' => "reveal-listing-$n-".uniqid(), 'summary' => 'S', 'attributes' => ['sharing' => 'Single'],
            'status' => 'published', 'published_at' => now()->subDay(),
        ]);
    }

    private function pass(User $u, ?string $start = null, int $days = 30): CustomerEntitlement
    {
        $plan = MarketplacePlan::where('code', 'customer_30d')->firstOrFail();
        $start = $start ? Carbon::parse($start) : now()->subDay();

        return CustomerEntitlement::create(['user_id' => $u->id, 'plan_id' => $plan->id, 'starts_at' => $start, 'ends_at' => $start->copy()->addDays($days), 'status' => 'active', 'source' => 'test', 'reveal_limit' => 10]);
    }

    private function reveal(User $u, CatalogListing $l)
    {
        return $this->actingAs($u)->postJson("/api/v1/marketplace/listings/{$l->slug}/reveal-contact");
    }

    // ---- access rules ------------------------------------------------------

    public function test_reveal_requires_sign_in(): void
    {
        $l = $this->listing();
        $this->postJson("/api/v1/marketplace/listings/{$l->slug}/reveal-contact")->assertStatus(401);
        $this->getJson("/api/v1/marketplace/listings/{$l->slug}/contact")->assertStatus(401);
    }

    public function test_an_unpaid_customer_gets_402_and_no_contact(): void
    {
        $u = $this->makeUser(['user']);
        $res = $this->reveal($u, $this->listing())->assertStatus(402)->assertJsonPath('error.code', 'plan_required');
        $this->assertStringNotContainsString('9811122233', $res->getContent());
        $this->assertStringNotContainsString('private@biz.example', $res->getContent());
        $this->assertSame(0, CustomerContactReveal::count());
    }

    public function test_an_expired_pass_cannot_reveal_even_a_listing_it_unlocked_before(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $u = $this->makeUser(['user']);
        $l = $this->listing();
        $this->pass($u);
        $this->reveal($u, $l)->assertOk();

        Carbon::setTestNow('2027-01-05 10:00:00'); // 35 days later: pass ended, listing's vendor window also ended
        $this->vendorWindowFor($l);
        $this->reveal($u, $l)->assertStatus(402)->assertJsonPath('error.code', 'plan_required');
        $this->actingAs($u)->getJson("/api/v1/marketplace/listings/{$l->slug}/contact")->assertStatus(402);
    }

    private function vendorWindowFor(CatalogListing $l): void
    {
        VendorEntitlement::create(['vendor_id' => $l->vendor_id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(20), 'listing_limit' => 5, 'banner_limit' => 1]);
    }

    public function test_a_scheduled_future_pass_is_not_an_active_pass(): void
    {
        $u = $this->makeUser(['user']);
        $this->pass($u, now()->addDays(3)->toDateTimeString());
        $this->reveal($u, $this->listing())->assertStatus(402)->assertJsonPath('error.code', 'plan_required');
    }

    public function test_the_listing_must_be_eligible_on_every_request(): void
    {
        $u = $this->makeUser(['user']);
        $this->pass($u);

        $draft = $this->listing(null, ['status' => 'draft', 'published_at' => null]);
        $future = $this->listing(null, ['published_at' => now()->addDay()]);
        $expired = $this->listing(null, ['expires_at' => now()->subHour()]);
        $suspended = $this->listing($this->vendor('suspended'));
        $unpaidVendor = $this->listing($this->vendor('verified', true, false));
        foreach ([$draft, $future, $expired, $suspended, $unpaidVendor] as $l) {
            $this->reveal($u, $l)->assertStatus(404)->assertJsonPath('error.code', 'listing_not_found');
        }
        $this->actingAs($u)->postJson('/api/v1/marketplace/listings/no-such-listing/reveal-contact')->assertStatus(404);
        $this->assertSame(0, CustomerContactReveal::count());
    }

    public function test_a_listing_that_stops_being_eligible_stops_revealing_even_if_unlocked_earlier(): void
    {
        $u = $this->makeUser(['user']);
        $this->pass($u);
        $l = $this->listing();
        $this->reveal($u, $l)->assertOk();

        $l->update(['status' => 'archived']);
        $this->reveal($u, $l)->assertStatus(404);
        $this->actingAs($u)->getJson("/api/v1/marketplace/listings/{$l->slug}/contact")->assertStatus(404);

        $l->update(['status' => 'published']);
        $l->vendor->update(['status' => 'suspended']);
        $this->reveal($u, $l)->assertStatus(404);
    }

    public function test_a_listing_without_a_contact_is_refused_and_costs_nothing(): void
    {
        $u = $this->makeUser(['user']);
        $this->pass($u);
        $this->reveal($u, $this->listing($this->vendor('verified', false)))->assertStatus(409)->assertJsonPath('error.code', 'contact_unavailable');
        $legacy = CatalogListing::create(['vendor_id' => null, 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'), 'city_id' => $this->domlur->city_id, 'locality_id' => $this->domlur->id,
            'title' => 'Legacy', 'slug' => 'legacy-'.uniqid(), 'summary' => 'S', 'attributes' => [], 'status' => 'published', 'published_at' => now()->subDay()]);
        $this->reveal($u, $legacy)->assertStatus(409);
        $this->assertSame(0, CustomerContactReveal::count());
    }

    // ---- allowance ---------------------------------------------------------

    public function test_first_reveal_returns_the_contact_and_charges_one(): void
    {
        $u = $this->makeUser(['user']);
        $this->pass($u);
        $l = $this->listing();

        $this->reveal($u, $l)->assertOk()
            ->assertJsonPath('data.contact.phone', '9811122233')->assertJsonPath('data.contact.email', 'private@biz.example')
            ->assertJsonPath('data.quota', ['limit' => 10, 'used' => 1, 'remaining' => 9, 'charged' => true]);
        $this->assertSame(1, CustomerContactReveal::count());
    }

    public function test_reopening_the_same_contact_costs_nothing_by_post_or_get(): void
    {
        $u = $this->makeUser(['user']);
        $this->pass($u);
        $l = $this->listing();
        $this->reveal($u, $l)->assertOk();

        $this->reveal($u, $l)->assertOk()->assertJsonPath('data.quota.charged', false)->assertJsonPath('data.quota.used', 1);
        $this->reveal($u, $l)->assertOk()->assertJsonPath('data.quota.used', 1);
        $this->actingAs($u)->getJson("/api/v1/marketplace/listings/{$l->slug}/contact")->assertOk()
            ->assertJsonPath('data.contact.phone', '9811122233')->assertJsonPath('data.quota.charged', false)->assertJsonPath('data.quota.used', 1);
        $this->assertSame(1, CustomerContactReveal::count());
    }

    public function test_viewing_a_locked_contact_never_unlocks_it(): void
    {
        $u = $this->makeUser(['user']);
        $this->pass($u);
        $l = $this->listing();

        $res = $this->actingAs($u)->getJson("/api/v1/marketplace/listings/{$l->slug}/contact")->assertStatus(409)->assertJsonPath('error.code', 'not_revealed');
        $this->assertStringNotContainsString('9811122233', $res->getContent());
        $this->assertSame(0, CustomerContactReveal::count());
    }

    public function test_ten_distinct_unlocks_then_the_eleventh_is_refused_but_old_ones_reopen(): void
    {
        $u = $this->makeUser(['user']);
        $this->pass($u);
        $listings = collect(range(1, 11))->map(fn () => $this->listing());

        foreach ($listings->take(10) as $i => $l) {
            $this->reveal($u, $l)->assertOk()->assertJsonPath('data.quota.used', $i + 1);
        }
        $res = $this->reveal($u, $listings[10])->assertStatus(402)->assertJsonPath('error.code', 'reveal_quota_exceeded')
            ->assertJsonPath('quota.limit', 10)->assertJsonPath('quota.used', 10);
        $this->assertStringNotContainsString('9811122233', $res->getContent());
        $this->assertSame(10, CustomerContactReveal::count());

        $this->reveal($u, $listings[0])->assertOk()->assertJsonPath('data.quota.charged', false);
        $this->assertSame(10, CustomerContactReveal::count());
    }

    public function test_allowances_are_per_customer(): void
    {
        $a = $this->makeUser(['user']);
        $b = $this->makeUser(['user']);
        $this->pass($a);
        $this->pass($b);
        $l = $this->listing();

        $this->reveal($a, $l)->assertOk()->assertJsonPath('data.quota.used', 1);
        $this->reveal($b, $l)->assertOk()->assertJsonPath('data.quota.used', 1);
        $this->assertSame(2, CustomerContactReveal::count());
    }

    public function test_renewal_starts_a_fresh_allowance_and_old_unlocks_do_not_carry_over(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $u = $this->makeUser(['user']);
        $l = $this->listing();
        $this->pass($u);
        $this->reveal($u, $l)->assertOk();

        Carbon::setTestNow('2027-01-05 10:00:00');
        $this->vendorWindowFor($l);
        $this->pass($u, '2027-01-05 10:00:00');
        $this->actingAs($u)->getJson("/api/v1/marketplace/listings/{$l->slug}/contact")->assertStatus(409); // not unlocked in the new period
        $this->reveal($u, $l)->assertOk()->assertJsonPath('data.quota.charged', true)->assertJsonPath('data.quota.used', 1);
    }

    // ---- privacy -----------------------------------------------------------

    public function test_reveal_responses_are_never_cacheable(): void
    {
        $u = $this->makeUser(['user']);
        $this->pass($u);
        $l = $this->listing();

        $responses = [
            $this->reveal($u, $l),
            $this->actingAs($u)->getJson("/api/v1/marketplace/listings/{$l->slug}/contact"),
            $this->reveal($this->makeUser(['user']), $l),                          // 402
            $this->actingAs($u)->postJson('/api/v1/marketplace/listings/nope/reveal-contact'), // 404
        ];
        foreach ($responses as $r) {
            $cc = (string) $r->headers->get('Cache-Control');
            $this->assertStringContainsString('no-store', $cc);
            $this->assertStringContainsString('private', $cc);
            $this->assertStringContainsString('Authorization', (string) $r->headers->get('Vary'));
        }
    }

    public function test_public_catalog_responses_never_contain_private_contact_details(): void
    {
        $u = $this->makeUser(['user']);
        $this->pass($u);
        $l = $this->listing();
        $this->reveal($u, $l)->assertOk();

        foreach (["/api/v1/marketplace/listings/{$l->slug}", '/api/v1/marketplace/listings', '/api/v1/marketplace/categories', '/api/v1/marketplace/categories/pg-rentals'] as $url) {
            $body = $this->getJson($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('9811122233', $body, $url);
            $this->assertStringNotContainsString('private@biz.example', $body, $url);
        }
        // and a signed-in caller's own pass state does not leak into the public listing either
        $this->actingAs($u)->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertOk()->assertJsonMissingPath('data.contact');
    }

    public function test_featured_banners_search_and_vendor_portal_lists_never_leak_the_contact(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $u = $this->makeUser(['user']);
        $this->pass($u);
        $l = $this->listing();
        \Illuminate\Support\Facades\Storage::disk('local')->put("banners/{$l->vendor_id}/b.png", 'x');
        \App\Models\CatalogBanner::create([
            'vendor_id' => $l->vendor_id, 'title' => 'Sponsor banner', 'alt_text' => 'A sponsor banner', 'image_path' => "banners/{$l->vendor_id}/b.png",
            'image_mime' => 'image/png', 'target_url' => 'https://shop.example.com/x', 'placement' => 'home_top',
            'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(10), 'status' => 'approved', 'submitted_at' => now()->subDays(2),
        ]);
        $this->reveal($u, $l)->assertOk();

        $urls = ['/api/v1/marketplace/featured', '/api/v1/marketplace/banners', '/api/v1/marketplace/banners?placement=home_top',
            '/api/v1/marketplace/listings?q=Reveal', '/api/v1/marketplace/listings?category=pg-rentals'];
        foreach ($urls as $url) {
            // Signed out AND signed in with a pass that already unlocked it: only the reveal endpoint returns a contact.
            foreach ([null, $u] as $who) {
                $res = $who ? $this->actingAs($who)->getJson($url) : $this->getJson($url);
                $body = $res->assertOk()->getContent();
                $this->assertStringNotContainsString('9811122233', $body, $url);
                $this->assertStringNotContainsString('private@biz.example', $body, $url);
            }
        }
        $this->assertNotEmpty($this->getJson('/api/v1/marketplace/banners')->json('data'));

        // The contact is not a search key either, so a search cannot be used to confirm a phone number or email.
        $this->getJson('/api/v1/marketplace/listings?q=9811122233')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/marketplace/listings?q=private@biz.example')->assertOk()->assertJsonCount(0, 'data');

        // A customer who is not a member of the business cannot read it through the vendor portal.
        $this->actingAs($u)->getJson("/api/v1/vendor/businesses/{$l->vendor_id}")->assertNotFound();
    }

    public function test_a_pass_that_was_revoked_or_has_ended_reveals_nothing_even_by_direct_api_call(): void
    {
        $u = $this->makeUser(['user']);
        $l = $this->listing();
        $pass = $this->pass($u);
        $this->reveal($u, $l)->assertOk();

        $pass->update(['status' => 'revoked']);
        $this->reveal($u, $l)->assertStatus(402)->assertJsonPath('error.code', 'plan_required');
        $res = $this->actingAs($u)->getJson("/api/v1/marketplace/listings/{$l->slug}/contact")->assertStatus(402);
        $this->assertStringNotContainsString('9811122233', $res->getContent());

        $pass->update(['status' => 'active', 'ends_at' => now()->subMinute()]);
        $this->reveal($u, $l)->assertStatus(402);
        $this->actingAs($u)->getJson("/api/v1/marketplace/listings/{$l->slug}/contact")->assertStatus(402);
        $this->assertSame('expired', $this->actingAs($u)->getJson('/api/v1/marketplace/billing/customer')->json('data.access.state'));
    }

    public function test_a_contact_typed_into_a_free_text_attribute_is_flagged_for_reviewers(): void
    {
        $v = $this->vendor();
        $cat = CatalogCategory::where('slug', 'mobiles-electronics')->firstOrFail();
        CatalogListing::create([
            'vendor_id' => $v->id, 'category_id' => $cat->id, 'city_id' => $v->city_id, 'locality_id' => $v->locality_id,
            'title' => 'Clean title', 'slug' => 'clean-'.uniqid(), 'summary' => 'Nothing here', 'description' => 'Nothing here either',
            'attributes' => ['brand' => 'Call 98111 22233', 'price' => 15000000], 'status' => 'pending', 'submitted_at' => now()->subHour(),
        ]);

        $queue = $this->actingAs($this->makeUser(['moderator']))->getJson('/api/v1/admin/marketplace/listings/queue')->assertOk()->json('data');
        $this->assertSame(['phone_number'], $queue[0]['flags']);

        // Numbers (a price) are not flagged, and digits from separate fields never join into one fake number.
        $this->assertSame([], \App\Services\Marketplace\ContactLeakDetector::scan('Clean', ['price' => 15000000]));
        $this->assertSame([], \App\Services\Marketplace\ContactLeakDetector::scan('Room 1234', ['floor' => '5678']));
        $this->assertSame(['email_address'], \App\Services\Marketplace\ContactLeakDetector::scan(null, ['brand' => 'me@biz.example']));
    }

    public function test_the_flag_off_hides_the_reveal_routes(): void
    {
        $u = $this->makeUser(['user']);
        $l = $this->listing();
        $this->pass($u);
        config(['marketplace.enabled' => false]);
        $this->reveal($u, $l)->assertNotFound();
        $this->actingAs($u)->getJson("/api/v1/marketplace/listings/{$l->slug}/contact")->assertNotFound();
    }

    public function test_the_property_contact_flow_is_unaffected_and_uses_its_own_quota(): void
    {
        $owner = $this->makeUser(['property_manager'], ['phone' => '9800001111']);
        $tenant = $this->makeUser(['tenant']);
        $this->pass($tenant);
        $property = $this->makeListing($owner);

        $this->actingAs($tenant)->postJson("/api/v1/listings/{$property->id}/reveal-contact")->assertOk()->assertJsonPath('data.contact.phone', '9800001111');
        $this->assertSame(0, CustomerContactReveal::count()); // the property flow never spends the marketplace pass
        $this->reveal($tenant, $this->listing())->assertOk()->assertJsonPath('data.quota.used', 1);
    }
}
