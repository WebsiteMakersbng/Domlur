<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\CatalogFieldDefinition;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\Locality;
use App\Support\Catalog\AttributeValidator;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Validation\ValidationException;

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

    public function test_seeder_creates_the_launch_categories_and_is_idempotent(): void
    {
        $expected = ['restaurants', 'pg-rentals', 'real-estate', 'clinics-hospitals', 'gyms-fitness', 'grocery-stores', 'salons-spas', 'home-services',
            'mobiles-electronics', 'vehicles', 'home-furniture', 'jobs', 'fashion-beauty', 'pets', 'agriculture-farming', 'education-tutoring'];
        $fieldCount = CatalogFieldDefinition::count();

        $this->seed(MarketplaceCategorySeeder::class);
        $this->seed(MarketplaceCategorySeeder::class);

        $this->assertSame(count(MarketplaceCategorySeeder::CATEGORIES), CatalogCategory::count());
        $this->assertEqualsCanonicalizing($expected, CatalogCategory::pluck('slug')->all());
        $this->assertSame($fieldCount, CatalogFieldDefinition::count());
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

    public function test_category_list_carries_the_type_choices_and_drops_archived_ones(): void
    {
        $find = fn (string $slug) => collect($this->getJson('/api/v1/marketplace/categories')->assertOk()->json('data'))->firstWhere('slug', $slug);

        $this->assertSame(['key' => 'gender', 'options' => ['Men', 'Women', 'Any']], $find('pg-rentals')['type_filter']);
        $this->assertNull($find('restaurants')['type_filter']);

        CatalogCategory::where('slug', 'pg-rentals')->firstOrFail()->fields()->where('key', 'gender')->update(['archived_at' => now()]);
        $this->assertNull($find('pg-rentals')['type_filter']);
    }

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

    public function test_slugs_filter_returns_only_the_eligible_ones_asked_for_without_counting_views(): void
    {
        $a = $this->listing('pg-rentals');
        $b = $this->listing('restaurants');
        $this->listing('pg-rentals'); // not asked for
        $hidden = $this->listing('pg-rentals', ['status' => 'draft']);

        $rows = $this->getJson("/api/v1/marketplace/listings?slugs={$a->slug},{$b->slug},{$hidden->slug},no-such-listing")
            ->assertOk()->assertJsonPath('meta.total', 2)->json('data');

        $this->assertEqualsCanonicalizing([$a->slug, $b->slug], array_column($rows, 'slug'));
        $this->assertDatabaseCount('catalog_listing_daily_views', 0);
    }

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

    public function test_sort_by_title_and_recent_are_applied_and_pending_listings_never_leak(): void
    {
        $this->listing('home-services', ['title' => 'Zeta Movers', 'published_at' => now()->subDays(3)]);
        $this->listing('home-services', ['title' => 'Alpha Cleaners', 'published_at' => now()->subDays(1)]);
        $this->listing('home-services', ['title' => 'Mid Plumbers', 'published_at' => now()->subDays(2)]);
        $this->listing('home-services', ['title' => 'Aaa Hidden', 'status' => 'pending']);

        $titles = fn (string $sort) => collect($this->getJson("/api/v1/marketplace/listings?sort=$sort")->assertOk()->json('data'))->pluck('title')->all();

        $this->assertSame(['Alpha Cleaners', 'Mid Plumbers', 'Zeta Movers'], $titles('title'));
        $this->assertSame(['Alpha Cleaners', 'Mid Plumbers', 'Zeta Movers'], $titles('recent'));
        $this->getJson('/api/v1/marketplace/listings?sort=bogus')->assertStatus(422);
    }

    public function test_search_combined_with_locality_and_empty_result_is_an_empty_list(): void
    {
        $this->listing('home-services', ['title' => 'Quick Plumbers']);
        $this->listing('home-services', ['title' => 'Quick Painters', 'locality_id' => $this->indira->id]);

        $this->getJson('/api/v1/marketplace/listings?q=quick&locality=indiranagar')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', 'Quick Painters');
        $this->getJson('/api/v1/marketplace/listings?q=nothing-matches')->assertOk()->assertJsonPath('meta.total', 0)->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/marketplace/listings?page=99')->assertOk()->assertJsonCount(0, 'data');
    }

    // ---- allowlist / privacy ----------------------------------------------

    public function test_public_listing_payload_is_an_exact_allowlist_with_no_contact_data(): void
    {
        $l = $this->listing('pg-rentals', ['attributes' => ['sharing' => 'Single', 'monthly_rent' => 9000]]);

        $card = $this->getJson('/api/v1/marketplace/listings')->json('data.0');
        $detail = $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->json('data');

        $cardKeys = ['id', 'slug', 'title', 'summary', 'category', 'city', 'locality', 'attributes', 'published_at', 'refreshed_at'];
        $this->assertEqualsCanonicalizing($cardKeys, array_keys($card));
        $this->assertEqualsCanonicalizing(array_merge($cardKeys, ['description', 'location']), array_keys($detail));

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

        $ok = AttributeValidator::clean($cat, ['sharing' => 'Single', 'monthly_rent' => '9000', 'meals_included' => true]);
        $this->assertSame(['sharing' => 'Single', 'meals_included' => true, 'monthly_rent' => 9000], $ok);

        foreach ([['nope' => 1], ['sharing' => 'Nope'], ['monthly_rent' => 'abc'], ['meals_included' => 'yes']] as $bad) {
            try {
                AttributeValidator::clean($cat, $bad);
                $this->fail('expected a validation error for '.json_encode($bad));
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
    }

    // ---- "Post your ad" steps: fields that depend on the chosen type ------------

    public function test_fields_that_do_not_apply_to_the_chosen_type_are_ignored(): void
    {
        $cat = CatalogCategory::where('slug', 'real-estate')->first();

        $flat = AttributeValidator::clean($cat, ['property_type' => 'Flat', 'listing_for' => 'Rent', 'bhk' => '2', 'super_area' => '1150', 'plot_area' => '2400', 'price' => 32000, 'security_deposit' => 100000]);
        $this->assertSame('2', $flat['bhk']);
        $this->assertSame(1150, $flat['super_area']);
        $this->assertArrayNotHasKey('plot_area', $flat);
        $this->assertSame(100000, $flat['security_deposit']);

        // For a plot for sale, BHK, built-up area and the rental-only deposit are dropped; plot area is kept.
        $plot = AttributeValidator::clean($cat, ['property_type' => 'Plot', 'listing_for' => 'Sale', 'bhk' => '2', 'super_area' => '1150', 'plot_area' => '2400', 'price' => 4500000, 'security_deposit' => 5]);
        $this->assertSame(['property_type' => 'Plot', 'listing_for' => 'Sale', 'plot_area' => 2400, 'price' => 4500000], array_intersect_key($plot, array_flip(['property_type', 'listing_for', 'plot_area', 'price', 'bhk', 'super_area', 'security_deposit'])));

        // A hidden field is skipped even when its value is invalid; a shown one is still checked.
        AttributeValidator::clean($cat, ['property_type' => 'Plot', 'bhk' => 'not-an-option']);
        $this->expectException(ValidationException::class);
        AttributeValidator::clean($cat, ['property_type' => 'Flat', 'bhk' => 'not-an-option']);
    }

    public function test_date_fields_accept_only_real_calendar_dates(): void
    {
        $cat = CatalogCategory::where('slug', 'pg-rentals')->first();
        $this->assertSame('2026-12-15', AttributeValidator::clean($cat, ['available_from' => '2026-12-15'])['available_from']);
        foreach (['2026-02-30', '15-12-2026', 'soon', 20261215] as $bad) {
            try {
                AttributeValidator::clean($cat, ['available_from' => $bad]);
                $this->fail('expected a validation error for '.json_encode($bad));
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('attributes.available_from', $e->errors());
            }
        }
    }

    public function test_the_fields_endpoint_tells_the_posting_page_where_and_when_to_ask_each_field(): void
    {
        $owner = $this->makeUser(['user']);
        $fields = collect($this->actingAs($owner)->getJson('/api/v1/vendor/categories/real-estate/fields')->assertOk()->json('data.fields'))->keyBy('key');

        $this->assertSame('type', $fields['property_type']['step']);
        $this->assertSame('intent', $fields['listing_for']['step']);
        $this->assertSame('price', $fields['price']['step']);
        $this->assertSame('details', $fields['facing']['step']);
        $this->assertSame(['key' => 'property_type', 'in' => ['Plot']], $fields['plot_area']['show_when']);
        $this->assertSame('sq ft', $fields['super_area']['unit']);
        $this->assertNull($fields['facing']['show_when']);
    }

    public function test_upgrading_existing_categories_adds_fields_and_options_without_undoing_staff_edits(): void
    {
        $cat = CatalogCategory::where('slug', 'real-estate')->first();
        // Simulate a database from before this change: older options, no layout, a missing field, and a staff edit.
        $type = CatalogFieldDefinition::where('category_id', $cat->id)->where('key', 'property_type')->first();
        $type->update(['options' => ['Flat', 'Villa', 'Plot', 'Commercial', 'Penthouse'], 'step' => null, 'label' => 'Kind of property']);
        CatalogFieldDefinition::where('category_id', $cat->id)->where('key', 'plot_area')->delete();

        (new MarketplaceCategorySeeder)->syncFields(appendOptions: true);

        $type->refresh();
        $this->assertSame(['Flat', 'Villa', 'Plot', 'Commercial', 'Penthouse', 'Office', 'Shop'], $type->options);
        $this->assertSame('type', $type->step);
        $this->assertSame('Kind of property', $type->label);
        $this->assertTrue(CatalogFieldDefinition::where('category_id', $cat->id)->where('key', 'plot_area')->exists());

        // A normal seeder run never touches options again.
        $type->update(['options' => ['Flat', 'Villa']]);
        (new MarketplaceCategorySeeder)->run();
        $this->assertSame(['Flat', 'Villa'], $type->fresh()->options);
    }

    // ---- runtime category management (no deploy) --------------------------

    public function test_super_admin_adds_a_category_without_any_code_change(): void
    {
        $admin = $this->makeUser(['super_admin']);
        $this->assertSame(count(MarketplaceCategorySeeder::CATEGORIES), CatalogCategory::count());

        // 1. Add the category + a typed attribute at runtime.
        $this->actingAs($admin)->postJson('/api/v1/admin/marketplace/categories', [
            'name' => 'Pet Care', 'description' => 'Vets, groomers and pet shops.', 'icon' => 'paw-print',
        ])->assertCreated()->assertJsonPath('data.slug', 'pet-care');

        $this->actingAs($admin)->postJson('/api/v1/admin/marketplace/categories/'.CatalogCategory::where('slug', 'pet-care')->value('id').'/fields', [
            'key' => 'pet_type', 'label' => 'Pets served', 'type' => 'multiselect', 'options' => ['Dogs', 'Cats', 'Birds'], 'is_filterable' => true,
        ])->assertCreated();

        $this->assertSame(count(MarketplaceCategorySeeder::CATEGORIES) + 1, CatalogCategory::count());

        // 2. It is live in the PUBLIC catalog immediately, with a real zero count.
        $public = collect($this->getJson('/api/v1/marketplace/categories')->json('data'));
        $this->assertCount(count(MarketplaceCategorySeeder::CATEGORIES) + 1, $public);
        $this->assertSame(0, $public->firstWhere('slug', 'pet-care')['listing_count']);
        $this->assertContains('pet_type', collect($this->getJson('/api/v1/marketplace/categories/pet-care')->json('data.filters'))->pluck('key')->all());

        // 3. A listing in it validates against the new attribute, shows up, and is filterable.
        $cat = CatalogCategory::where('slug', 'pet-care')->first();
        $this->listing('pet-care', ['attributes' => AttributeValidator::clean($cat, ['pet_type' => ['Dogs']])]);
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
        $this->assertSame(count(MarketplaceCategorySeeder::CATEGORIES), CatalogCategory::count());
    }

    public function test_guest_cannot_reach_admin_category_management(): void
    {
        $this->postJson('/api/v1/admin/marketplace/categories', ['name' => 'X'])->assertUnauthorized();
        $this->getJson('/api/v1/admin/marketplace/categories')->assertUnauthorized();
        $this->assertSame(count(MarketplaceCategorySeeder::CATEGORIES), CatalogCategory::count());
    }
}
