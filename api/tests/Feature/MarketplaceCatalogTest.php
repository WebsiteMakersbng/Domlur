<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\Locality;
use Database\Seeders\MarketplaceCategorySeeder;

/** Slice 1 — catalog: seeding, eligibility, counts, filters, allowlist, flag and runtime category management. */
class MarketplaceCatalogTest extends ApiTestCase
{
    private City $city;

    private Locality $domlur;

    private Locality $indira;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.enabled' => true]);
        $this->seed(MarketplaceCategorySeeder::class);
        $this->city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $this->domlur = Locality::firstOrCreate(['city_id' => $this->city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
        $this->indira = Locality::firstOrCreate(['city_id' => $this->city->id, 'slug' => 'indiranagar'], ['name' => 'Indiranagar']);
    }

    private function listing(string $category, array $attrs = []): CatalogListing
    {
        static $n = 0;
        $n++;

        return CatalogListing::create(array_merge([
            'category_id' => CatalogCategory::where('slug', $category)->value('id'),
            'city_id' => $this->city->id,
            'locality_id' => $this->domlur->id,
            'title' => "Test listing $n",
            'slug' => "test-listing-$n",
            'summary' => "Summary $n",
            'description' => "Description $n",
            'attributes' => [],
            'status' => 'published',
            'published_at' => now()->subDay(),
        ], $attrs));
    }

    private function liveCount(string $slug): int
    {
        $rows = $this->getJson('/api/v1/marketplace/categories')->assertOk()->json('data');

        return collect($rows)->firstWhere('slug', $slug)['listing_count'];
    }

    // ---- flag --------------------------------------------------------------

    public function test_flag_off_makes_every_marketplace_route_404(): void
    {
        config(['marketplace.enabled' => false]);
        $admin = $this->makeUser(['super_admin']);

        $this->getJson('/api/v1/marketplace/categories')->assertNotFound();
        $this->getJson('/api/v1/marketplace/listings')->assertNotFound();
        $this->actingAs($admin)->getJson('/api/v1/admin/marketplace/categories')->assertNotFound();
    }

    // ---- seeding -----------------------------------------------------------

    public function test_seeder_creates_the_eight_categories_and_is_idempotent(): void
    {
        $expected = ['restaurants', 'pg-rentals', 'real-estate', 'clinics-hospitals', 'gyms-fitness', 'grocery-stores', 'salons-spas', 'home-services'];
        $fieldCount = \App\Models\CatalogFieldDefinition::count();

        $this->seed(MarketplaceCategorySeeder::class);
        $this->seed(MarketplaceCategorySeeder::class);

        $this->assertSame(8, CatalogCategory::count());
        $this->assertEqualsCanonicalizing($expected, CatalogCategory::pluck('slug')->all());
        $this->assertSame($fieldCount, \App\Models\CatalogFieldDefinition::count());
    }

    public function test_seeder_does_not_overwrite_staff_edits(): void
    {
        CatalogCategory::where('slug', 'restaurants')->update(['name' => 'Eateries', 'archived_at' => now()]);

        $this->seed(MarketplaceCategorySeeder::class);

        $c = CatalogCategory::where('slug', 'restaurants')->first();
        $this->assertSame('Eateries', $c->name);
        $this->assertNotNull($c->archived_at);
    }

    // ---- eligibility + real counts ----------------------------------------

    public function test_counts_are_real_and_only_count_eligible_listings(): void
    {
        $this->assertSame(0, $this->liveCount('pg-rentals'));

        $this->listing('pg-rentals');                                                           // eligible
        $this->listing('pg-rentals');                                                           // eligible
        $this->listing('pg-rentals', ['status' => 'draft', 'published_at' => null]);            // draft
        $this->listing('pg-rentals', ['status' => 'pending', 'published_at' => null]);          // pending
        $this->listing('pg-rentals', ['status' => 'rejected']);                                 // rejected
        $this->listing('pg-rentals', ['status' => 'archived']);                                 // archived
        $this->listing('pg-rentals', ['expires_at' => now()->subMinute()]);                     // expired
        $this->listing('pg-rentals', ['published_at' => now()->addDay()]);                      // not live yet
        $this->listing('home-services');                                                        // other category

        $this->assertSame(2, $this->liveCount('pg-rentals'));
        $this->assertSame(1, $this->liveCount('home-services'));
        $this->assertSame(0, $this->liveCount('restaurants'));
    }

    public function test_listing_that_expires_drops_out_of_counts_and_search(): void
    {
        $l = $this->listing('pg-rentals', ['expires_at' => now()->addHour()]);
        $this->assertSame(1, $this->liveCount('pg-rentals'));

        $l->update(['expires_at' => now()->subSecond()]);

        $this->assertSame(0, $this->liveCount('pg-rentals'));
        $this->getJson('/api/v1/marketplace/listings?category=pg-rentals')->assertJsonPath('meta.total', 0);
        $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertNotFound();
    }

    public function test_ineligible_listing_detail_is_404(): void
    {
        foreach (['draft', 'pending', 'rejected', 'archived'] as $status) {
            $l = $this->listing('pg-rentals', ['status' => $status]);
            $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertNotFound();
        }
    }

    // ---- filters / pagination ---------------------------------------------

    public function test_category_and_locality_filters(): void
    {
        $a = $this->listing('pg-rentals');
        $this->listing('pg-rentals', ['locality_id' => $this->indira->id]);
        $this->listing('home-services');

        $this->getJson('/api/v1/marketplace/listings?category=pg-rentals')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/marketplace/listings?category=pg-rentals&locality=domlur')
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.slug', $a->slug);
        $this->getJson('/api/v1/marketplace/listings?locality=domlur')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/marketplace/listings?locality=no-such-place')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/marketplace/listings?category=nope')->assertNotFound()->assertJsonPath('error.code', 'category_not_found');
    }

    public function test_category_show_returns_filters_and_only_localities_with_listings(): void
    {
        $this->listing('pg-rentals');
        $this->listing('pg-rentals');
        $this->listing('pg-rentals', ['locality_id' => $this->indira->id, 'status' => 'draft']);

        $res = $this->getJson('/api/v1/marketplace/categories/pg-rentals')->assertOk();

        $res->assertJsonPath('data.category.listing_count', 2);
        $localities = collect($res->json('data.localities'));
        $this->assertSame(['domlur'], $localities->pluck('slug')->all());
        $this->assertSame(2, $localities->first()['listing_count']);
        $this->assertContains('sharing', collect($res->json('data.filters'))->pluck('key')->all());
    }

    public function test_keyword_search_matches_title_and_escapes_wildcards(): void
    {
        $this->listing('home-services', ['title' => 'Sparkle Cleaning', 'summary' => 'x', 'description' => 'x']);
        $this->listing('home-services', ['title' => 'Other', 'summary' => 'x', 'description' => 'x']);

        $this->getJson('/api/v1/marketplace/listings?q=sparkle')->assertJsonPath('meta.total', 1);
        // '%' is a literal, not a match-everything wildcard.
        $this->getJson('/api/v1/marketplace/listings?q=%25')->assertJsonPath('meta.total', 0);
    }

    public function test_attribute_filters_for_select_boolean_number_and_multiselect(): void
    {
        $this->listing('pg-rentals', ['attributes' => ['sharing' => 'Single', 'monthly_rent' => 12000, 'meals_included' => true]]);
        $this->listing('pg-rentals', ['attributes' => ['sharing' => '2-sharing', 'monthly_rent' => 7000, 'meals_included' => false]]);
        $this->listing('restaurants', ['attributes' => ['cuisine' => ['South Indian', 'Chinese']]]);
        $this->listing('restaurants', ['attributes' => ['cuisine' => ['Continental']]]);

        $this->getJson('/api/v1/marketplace/listings?category=pg-rentals&attr[sharing]=Single')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/marketplace/listings?category=pg-rentals&attr[meals_included]=true')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/marketplace/listings?category=pg-rentals&attr[monthly_rent][max]=8000')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/marketplace/listings?category=pg-rentals&attr[monthly_rent][min]=5000&attr[monthly_rent][max]=13000')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/marketplace/listings?category=restaurants&attr[cuisine]=Chinese')->assertJsonPath('meta.total', 1);
        // A key that is not a configured filter is ignored, never interpolated into a query.
        $this->getJson('/api/v1/marketplace/listings?category=pg-rentals&attr[id)%20or%201=1--]=x')->assertOk()->assertJsonPath('meta.total', 2);
    }

    public function test_pagination_meta_and_per_page_cap(): void
    {
        foreach (range(1, 15) as $i) {
            $this->listing('home-services');
        }

        $this->getJson('/api/v1/marketplace/listings?per_page=10&page=2')
            ->assertOk()
            ->assertJsonPath('meta.total', 15)
            ->assertJsonPath('meta.page', 2)
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(5, 'data');

        $this->assertSame(config('marketplace.pagination.max_per_page'), $this->getJson('/api/v1/marketplace/listings?per_page=9999')->json('meta.per_page'));
    }

    // ---- allowlist / privacy ----------------------------------------------

    public function test_public_listing_payload_is_an_exact_allowlist_with_no_contact_data(): void
    {
        $l = $this->listing('pg-rentals', ['attributes' => ['sharing' => 'Single', 'monthly_rent' => 9000]]);

        $card = $this->getJson('/api/v1/marketplace/listings')->json('data.0');
        $detail = $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->json('data');

        $cardKeys = ['id', 'slug', 'title', 'summary', 'category', 'city', 'locality', 'attributes', 'published_at', 'refreshed_at'];
        $this->assertEqualsCanonicalizing($cardKeys, array_keys($card));
        $this->assertEqualsCanonicalizing(array_merge($cardKeys, ['description']), array_keys($detail));

        $json = json_encode([$card, $detail]);
        foreach (['phone', 'email', 'whatsapp', 'contact', 'owner', 'vendor', 'status', 'expires_at'] as $forbidden) {
            $this->assertStringNotContainsStringIgnoringCase("\"$forbidden\"", $json, "public payload must not expose '$forbidden'");
        }
    }

    public function test_attributes_are_typed_and_limited_to_defined_active_fields(): void
    {
        $l = $this->listing('pg-rentals', ['attributes' => ['sharing' => 'Single', 'monthly_rent' => 9000, 'secret_note' => 'internal only']]);

        $attrs = collect($this->getJson("/api/v1/marketplace/listings/{$l->slug}")->json('data.attributes'));

        $this->assertEqualsCanonicalizing(['sharing', 'monthly_rent'], $attrs->pluck('key')->all());
        $this->assertSame('Monthly rent (₹)', $attrs->firstWhere('key', 'monthly_rent')['label']);
        $this->assertSame(9000, $attrs->firstWhere('key', 'monthly_rent')['value']);
    }

    public function test_guest_can_browse_without_a_token(): void
    {
        $this->listing('pg-rentals');

        $this->getJson('/api/v1/marketplace/categories')->assertOk();
        $this->getJson('/api/v1/marketplace/listings')->assertOk();
    }

    // ---- attribute validation ---------------------------------------------

    public function test_attribute_validator_rejects_unknown_and_invalid_values(): void
    {
        $cat = CatalogCategory::where('slug', 'pg-rentals')->first();

        $ok = \App\Support\Catalog\AttributeValidator::clean($cat, ['sharing' => 'Single', 'monthly_rent' => '9000', 'meals_included' => true]);
        $this->assertSame(['sharing' => 'Single', 'monthly_rent' => 9000, 'meals_included' => true], $ok);

        foreach ([['nope' => 1], ['sharing' => 'Nope'], ['monthly_rent' => 'abc'], ['meals_included' => 'yes']] as $bad) {
            try {
                \App\Support\Catalog\AttributeValidator::clean($cat, $bad);
                $this->fail('expected a validation error for '.json_encode($bad));
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
    }

    // ---- runtime category management (no deploy) --------------------------

    public function test_super_admin_adds_a_ninth_category_without_any_code_change(): void
    {
        $admin = $this->makeUser(['super_admin']);
        $this->assertSame(8, CatalogCategory::count());

        // 1. Add the category + a typed attribute at runtime.
        $this->actingAs($admin)->postJson('/api/v1/admin/marketplace/categories', [
            'name' => 'Pet Care', 'description' => 'Vets, groomers and pet shops.', 'icon' => 'paw-print',
        ])->assertCreated()->assertJsonPath('data.slug', 'pet-care');

        $this->actingAs($admin)->postJson('/api/v1/admin/marketplace/categories/'.CatalogCategory::where('slug', 'pet-care')->value('id').'/fields', [
            'key' => 'pet_type', 'label' => 'Pets served', 'type' => 'multiselect', 'options' => ['Dogs', 'Cats', 'Birds'], 'is_filterable' => true,
        ])->assertCreated();

        $this->assertSame(9, CatalogCategory::count());

        // 2. It is live in the PUBLIC catalog immediately, with a real zero count.
        $public = collect($this->getJson('/api/v1/marketplace/categories')->json('data'));
        $this->assertCount(9, $public);
        $this->assertSame(0, $public->firstWhere('slug', 'pet-care')['listing_count']);
        $this->assertContains('pet_type', collect($this->getJson('/api/v1/marketplace/categories/pet-care')->json('data.filters'))->pluck('key')->all());

        // 3. A listing in it validates against the new attribute, shows up, and is filterable.
        $cat = CatalogCategory::where('slug', 'pet-care')->first();
        $this->listing('pet-care', ['attributes' => \App\Support\Catalog\AttributeValidator::clean($cat, ['pet_type' => ['Dogs']])]);
        $this->assertSame(1, $this->liveCount('pet-care'));
        $this->getJson('/api/v1/marketplace/listings?category=pet-care&attr[pet_type]=Dogs')->assertJsonPath('meta.total', 1);

        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.category_created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.field_created']);
    }

    public function test_archiving_hides_a_category_and_its_listings_and_restore_brings_them_back(): void
    {
        $admin = $this->makeUser(['super_admin']);
        $cat = CatalogCategory::where('slug', 'pg-rentals')->first();
        $l = $this->listing('pg-rentals');

        $this->actingAs($admin)->postJson("/api/v1/admin/marketplace/categories/{$cat->id}/archive")->assertOk();

        $this->assertNotContains('pg-rentals', collect($this->getJson('/api/v1/marketplace/categories')->json('data'))->pluck('slug')->all());
        $this->getJson('/api/v1/marketplace/categories/pg-rentals')->assertNotFound();
        $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertNotFound();
        $this->getJson('/api/v1/marketplace/listings')->assertJsonPath('meta.total', 0);
        $this->assertDatabaseHas('catalog_listings', ['id' => $l->id]); // archived, never deleted

        $this->actingAs($admin)->postJson("/api/v1/admin/marketplace/categories/{$cat->id}/restore")->assertOk();
        $this->assertSame(1, $this->liveCount('pg-rentals'));
    }

    public function test_slug_is_immutable_and_duplicate_slug_is_rejected(): void
    {
        $admin = $this->makeUser(['super_admin']);
        $cat = CatalogCategory::where('slug', 'pg-rentals')->first();

        $this->actingAs($admin)->putJson("/api/v1/admin/marketplace/categories/{$cat->id}", ['name' => 'Rentals & PGs', 'slug' => 'hacked'])->assertOk();
        $cat->refresh();
        $this->assertSame('pg-rentals', $cat->slug);
        $this->assertSame('Rentals & PGs', $cat->name);

        $this->actingAs($admin)->postJson('/api/v1/admin/marketplace/categories', ['name' => 'Clash', 'slug' => 'pg-rentals'])->assertStatus(422);
    }

    public function test_only_a_super_admin_can_manage_categories(): void
    {
        $this->actingAs($this->makeUser(['moderator']))->postJson('/api/v1/admin/marketplace/categories', ['name' => 'X'])->assertForbidden();
        $this->actingAs($this->makeUser(['property_manager']))->postJson('/api/v1/admin/marketplace/categories', ['name' => 'X'])->assertForbidden();
        $this->actingAs($this->makeUser(['tenant']))->getJson('/api/v1/admin/marketplace/categories')->assertForbidden();
        $this->assertSame(8, CatalogCategory::count());
    }

    public function test_guest_cannot_reach_admin_category_management(): void
    {
        $this->postJson('/api/v1/admin/marketplace/categories', ['name' => 'X'])->assertUnauthorized();
        $this->getJson('/api/v1/admin/marketplace/categories')->assertUnauthorized();
        $this->assertSame(8, CatalogCategory::count());
    }
}
