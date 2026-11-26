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
use App\Support\Catalog\ListingLocation;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Support\Facades\Storage;

/**
 * "Exact location is a Premium feature": a service's optional exact pin is shown only to a viewer with an active
 * customer pass (without spending a contact unlock); everyone else gets an approximate circle.
 */
class MarketplaceListingLocationTest extends ApiTestCase
{
    private const PIN = ['lat' => 12.9634567, 'lng' => 77.6412345];

    private Locality $domlur;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.enabled' => true]);
        Storage::fake('local');
        $this->seed(MarketplaceCategorySeeder::class);
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $this->domlur = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
        $this->domlur->update(['lat' => 12.961, 'lng' => 77.6387]);
    }

    // ---- helpers -----------------------------------------------------------

    private function vendor(?User $owner = null): Vendor
    {
        $owner ??= $this->makeUser(['user']);
        $v = Vendor::create([
            'name' => 'Biz '.uniqid(), 'slug' => 'biz-'.uniqid(), 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'),
            'city_id' => $this->domlur->city_id, 'locality_id' => $this->domlur->id, 'description' => 'A fictional business', 'status' => 'verified',
            'submitted_at' => now()->subHours(5),
        ]);
        $v->members()->attach($owner->id, ['role' => 'owner']);
        $v->contact()->create(['phone' => '9811122233', 'email' => 'private@biz.example', 'consent_at' => now()]);
        VendorEntitlement::create(['vendor_id' => $v->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29), 'listing_limit' => 5, 'banner_limit' => 1]);

        return $v;
    }

    private function listing(?Vendor $v = null, array $over = []): CatalogListing
    {
        static $n = 0;
        $n++;
        $v ??= $this->vendor();

        return CatalogListing::create($over + [
            'vendor_id' => $v->id, 'category_id' => $v->category_id, 'city_id' => $v->city_id, 'locality_id' => $v->locality_id,
            'title' => "Located listing $n", 'slug' => "located-listing-$n-".uniqid(), 'summary' => 'S', 'attributes' => ['sharing' => 'Single'],
            'status' => 'published', 'published_at' => now()->subDay(),
        ] + self::PIN);
    }

    private function pass(User $u, bool $expired = false): CustomerEntitlement
    {
        $plan = MarketplacePlan::where('code', 'customer_30d')->firstOrFail();
        $start = $expired ? now()->subDays(40) : now()->subDay();

        return CustomerEntitlement::create(['user_id' => $u->id, 'plan_id' => $plan->id, 'starts_at' => $start, 'ends_at' => $start->copy()->addDays(30), 'status' => 'active', 'source' => 'test', 'reveal_limit' => 10]);
    }

    private function detail(CatalogListing $l, ?User $as = null)
    {
        return ($as ? $this->actingAs($as) : $this)->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertOk();
    }

    // ---- vendor side -------------------------------------------------------

    public function test_a_vendor_can_save_validate_and_clear_a_pin(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        $fields = ['category' => 'pg-rentals', 'title' => 'Fictional pinned PG', 'attributes' => ['sharing' => 'Single']];

        $this->actingAs($owner)->postJson($base, $fields + ['lat' => 91, 'lng' => 77.6])->assertUnprocessable()->assertJsonValidationErrors(['lat'], 'error.fields');
        $this->postJson($base, $fields + ['lat' => 12.96, 'lng' => 181])->assertUnprocessable()->assertJsonValidationErrors(['lng'], 'error.fields');
        $this->postJson($base, $fields + ['lat' => 12.96])->assertUnprocessable()->assertJsonValidationErrors(['lng'], 'error.fields');
        $this->postJson($base, $fields + ['lng' => 77.6])->assertUnprocessable()->assertJsonValidationErrors(['lat'], 'error.fields');
        // Mumbai is far more than 50 km from Domlur.
        $this->postJson($base, $fields + ['lat' => 19.076, 'lng' => 72.8777])->assertUnprocessable()->assertJsonValidationErrors(['lat'], 'error.fields');
        $this->assertSame(0, CatalogListing::count());

        $created = $this->postJson($base, $fields + self::PIN)->assertCreated()
            ->assertJsonPath('data.lat', self::PIN['lat'])->assertJsonPath('data.lng', self::PIN['lng'])->json('data');
        $this->getJson("$base/{$created['id']}")->assertOk()->assertJsonPath('data.lat', self::PIN['lat']);

        // A text-only edit of a draft keeps the pin; clear_location removes it.
        $this->putJson("$base/{$created['id']}", ['title' => 'Fictional pinned PG renamed'])->assertOk()->assertJsonPath('data.lat', self::PIN['lat']);
        $this->putJson("$base/{$created['id']}", ['clear_location' => true])->assertOk()->assertJsonPath('data.lat', null)->assertJsonPath('data.lng', null);
        $this->putJson("$base/{$created['id']}", ['lat' => 12.97, 'lng' => 77.64])->assertOk()->assertJsonPath('data.lat', 12.97);
    }

    public function test_a_pin_change_on_a_live_listing_is_staged_and_applied_on_approval(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $l = $this->listing($v);
        $base = "/api/v1/vendor/businesses/{$v->id}/listings/{$l->id}";
        $moved = ['lat' => 12.9701234, 'lng' => 77.6456789];

        $this->actingAs($owner)->putJson($base, $moved)->assertOk()->assertJsonPath('data.revision_pending', true)
            ->assertJsonPath('data.lat', self::PIN['lat']);
        $this->assertSame(self::PIN['lat'], $l->fresh()->lat);
        // A later text-only change keeps the pin already queued in this revision.
        $this->putJson($base, ['title' => 'Fictional live listing renamed'])->assertOk();
        $this->getJson($base)->assertOk()->assertJsonPath('data.pending_revision.data.lat', $moved['lat'])
            ->assertJsonPath('data.pending_revision.data.lng', $moved['lng']);

        $rev = $l->revisions()->where('status', 'pending')->firstOrFail();
        $this->actingAs($this->makeUser(['moderator']))->postJson("/api/v1/admin/marketplace/listing-revisions/{$rev->id}/approve")->assertOk();
        $fresh = $l->fresh();
        $this->assertSame($moved['lat'], $fresh->lat);
        $this->assertSame($moved['lng'], $fresh->lng);
        $this->assertSame('Fictional live listing renamed', $fresh->title);
    }

    public function test_a_text_only_edit_of_a_live_listing_keeps_the_live_pin_and_clearing_is_staged(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $l = $this->listing($v);
        $base = "/api/v1/vendor/businesses/{$v->id}/listings/{$l->id}";
        $moderator = $this->makeUser(['moderator']);

        $this->actingAs($owner)->putJson($base, ['title' => 'Fictional text change'])->assertOk();
        $rev = $l->revisions()->where('status', 'pending')->firstOrFail();
        $this->actingAs($moderator)->postJson("/api/v1/admin/marketplace/listing-revisions/{$rev->id}/approve")->assertOk();
        $this->assertSame(self::PIN['lat'], $l->fresh()->lat);

        $this->actingAs($owner)->putJson($base, ['clear_location' => true])->assertOk();
        $this->assertSame(self::PIN['lat'], $l->fresh()->lat, 'the live pin stays until the change is approved');
        $rev = $l->revisions()->where('status', 'pending')->firstOrFail();
        $this->actingAs($moderator)->postJson("/api/v1/admin/marketplace/listing-revisions/{$rev->id}/approve")->assertOk();
        $this->assertNull($l->fresh()->lat);
        $this->assertNull($l->fresh()->lng);
    }

    // ---- public side -------------------------------------------------------

    public function test_guests_users_without_a_pass_and_expired_passes_get_only_the_approximate_area(): void
    {
        $l = $this->listing();
        $noPass = $this->makeUser(['user']);
        $expired = $this->makeUser(['user']);
        $this->pass($expired, expired: true);

        $guest = $this->detail($l);
        foreach ([$guest, $this->detail($l, $noPass), $this->detail($l, $expired)] as $res) {
            $res->assertJsonPath('data.location.locked', true)->assertJsonPath('data.location.exact', null)
                ->assertJsonPath('data.location.approx.radius_m', 800);
            $this->assertStringNotContainsString('12.9634567', $res->getContent());
            $this->assertStringNotContainsString('77.6412345', $res->getContent());
        }
    }

    public function test_an_active_pass_sees_the_exact_pin_without_spending_a_reveal_and_the_response_is_private(): void
    {
        $l = $this->listing();
        $u = $this->makeUser(['user']);
        $this->pass($u);

        $res = $this->detail($l, $u)->assertJsonPath('data.location.locked', false)
            ->assertJsonPath('data.location.exact.lat', self::PIN['lat'])->assertJsonPath('data.location.exact.lng', self::PIN['lng']);
        $this->assertSame(0, CustomerContactReveal::count());
        $cache = (string) $res->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cache);
        $this->assertStringContainsString('no-store', $cache);
        $this->assertStringNotContainsString('public', $cache);
        $this->assertStringContainsString('Authorization', (string) $res->headers->get('Vary'));
        $this->actingAs($u)->getJson('/api/v1/marketplace/billing/customer')->assertOk()->assertJsonPath('data.access.reveals.used', 0);
    }

    public function test_the_circle_contains_the_pin_off_centre_and_is_stable(): void
    {
        foreach (range(1, 12) as $i) {
            $l = $this->listing();
            $a = $this->detail($l)->json('data.location.approx');
            $this->assertSame($a, $this->detail($l)->json('data.location.approx'), 'stable between requests');
            $d = ListingLocation::distanceM($a['lat'], $a['lng'], self::PIN['lat'], self::PIN['lng']);
            $this->assertLessThan($a['radius_m'], $d, "pin inside the circle (listing {$l->id})");
            $this->assertGreaterThan(100, $d, "circle not centred on the pin (listing {$l->id})");
            $this->assertSame(round($a['lat'], 3), $a['lat']);
        }
    }

    public function test_a_listing_without_a_pin_falls_back_to_the_locality_and_without_either_has_no_location(): void
    {
        $plain = $this->listing(null, ['lat' => null, 'lng' => null]);
        $this->detail($plain)->assertJsonPath('data.location.approx.lat', 12.961)->assertJsonPath('data.location.approx.lng', 77.6387)
            ->assertJsonPath('data.location.approx.radius_m', 1500)->assertJsonPath('data.location.locked', false)
            ->assertJsonPath('data.location.exact', null);

        $nowhere = Locality::create(['city_id' => $this->domlur->city_id, 'slug' => 'nowhere-'.uniqid(), 'name' => 'Unmapped area']);
        $none = $this->listing(null, ['lat' => null, 'lng' => null, 'locality_id' => $nowhere->id]);
        $this->detail($none)->assertJsonPath('data.location', null);
    }

    public function test_cards_index_featured_and_search_never_carry_the_pin(): void
    {
        $l = $this->listing(null, ['title' => 'Fictional searchable pinned PG']);
        $u = $this->makeUser(['user']);
        $this->pass($u);

        foreach ([
            '/api/v1/marketplace/listings',
            '/api/v1/marketplace/listings?q=searchable',
            '/api/v1/marketplace/listings?category=pg-rentals',
            '/api/v1/marketplace/featured',
            '/api/v1/marketplace/categories/pg-rentals',
        ] as $url) {
            $body = $this->actingAs($u)->getJson($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('12.9634567', $body, $url);
            $this->assertStringNotContainsString('77.6412345', $body, $url);
            $this->assertStringNotContainsString('"location"', $body, $url);
        }
        $this->assertStringContainsString($l->slug, $this->getJson('/api/v1/marketplace/listings?q=searchable')->getContent());
    }
}
